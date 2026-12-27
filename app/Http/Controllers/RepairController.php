<?php

namespace App\Http\Controllers;

use App\Models\AppNotification;
use App\Models\MaintenanceRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RepairController extends Controller
{
    public function index(Request $request): View
    {
        $user = Auth::user();
        $query = MaintenanceRequest::with('unit.property', 'tenant', 'maintainer')->latest();
        match ($user->role) {
            'tenant' => $query->where('tenant_id', $user->id),
            'maintainer' => $query->where('maintainer_id', $user->id),
            'landlord' => $query->whereHas('unit.property', fn ($q) => $q->where('landlord_id', $user->id)),
            default => $query->where('organization_id', $this->organizationId()),
        };

        if ($request->filled('priority')) $query->where('priority', $request->string('priority'));
        if ($request->query('status') === 'pending') {
            $query->whereIn('status', ['open', 'assigned']);
        } elseif ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        return view('repairs.index', [
            'repairs' => $query->paginate(14)->withQueryString(),
            'maintainers' => User::where('organization_id', $this->organizationId())->where('role', 'maintainer')->get(),
        ]);
    }

    public function create(): View
    {
        abort_unless(Auth::user()->role === 'tenant', 403);
        $lease = Auth::user()->leases()->with('unit.property')->where('status', 'active')->firstOrFail();

        return view('repairs.create', compact('lease'));
    }

    public function store(Request $request): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($user->role === 'tenant', 403);
        $lease = $user->leases()->where('status', 'active')->firstOrFail();
        $data = $request->validate([
            'title' => ['required', 'string', 'max:140'],
            'description' => ['required', 'string', 'max:3000'],
            'preferred_visit_at' => ['nullable', 'date', 'after:now'],
            'photos' => ['nullable', 'array', 'max:5'],
            'photos.*' => ['image', 'max:8192'],
            'client_uuid' => ['nullable', 'uuid'],
        ]);

        $paths = [];
        foreach ($request->file('photos', []) as $photo) {
            $paths[] = $photo->store('repairs/'.$lease->id, 'public');
        }
        [$priority, $tips] = $this->triage($data['title'].' '.$data['description']);
        $repair = MaintenanceRequest::create([
            'organization_id' => $this->organizationId(),
            'unit_id' => $lease->unit_id,
            'tenant_id' => $user->id,
            'title' => $data['title'],
            'description' => $data['description'],
            'preferred_visit_at' => $data['preferred_visit_at'] ?? null,
            'photos' => $paths,
            'priority' => $priority,
            'safe_tips' => $tips,
            'status' => 'open',
        ]);

        User::where('organization_id', $this->organizationId())->whereIn('role', ['owner', 'staff'])->each(function (User $manager) use ($repair) {
            AppNotification::create([
                'organization_id' => $repair->organization_id,
                'user_id' => $manager->id,
                'title' => __('New ').$repair->priority.' repair',
                'body' => $repair->title,
                'type' => 'maintenance',
            ]);
        });

        return redirect()->route('repairs.show', $repair)->with('success', __('Repair request saved. The safe-waiting guidance is ready.'));
    }

    public function show(MaintenanceRequest $repair): View
    {
        $this->authorizeRepair($repair);
        $repair->load('unit.property', 'tenant', 'maintainer');

        return view('repairs.show', [
            'repair' => $repair,
            'maintainers' => User::where('organization_id', $this->organizationId())->where('role', 'maintainer')->get(),
        ]);
    }

    public function update(Request $request, MaintenanceRequest $repair): RedirectResponse
    {
        $this->authorizeRepair($repair);
        $user = Auth::user();
        abort_unless($user->isManager() || $user->role === 'maintainer', 403);
        $data = $request->validate([
            'maintainer_id' => ['nullable', 'exists:users,id'],
            'status' => ['required', 'in:open,assigned,on_my_way,in_progress,completed'],
            'priority' => ['required', 'in:low,normal,high,urgent'],
            'cost' => ['nullable', 'numeric', 'min:0'],
            'labor_hours' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'proof_photos' => ['nullable', 'array', 'max:5'],
            'proof_photos.*' => ['image', 'max:8192'],
        ]);

        if ($user->role === 'maintainer') {
            abort_unless($repair->maintainer_id === $user->id, 403);
            unset($data['maintainer_id']);
        } elseif (array_key_exists('maintainer_id', $data) && $data['maintainer_id'] !== null) {
            abort_unless(User::whereKey($data['maintainer_id'])->where('organization_id', $this->organizationId())->where('role', 'maintainer')->exists(), 422, __('Choose a maintainer in this organization.'));
        }

        $proof = $repair->proof_photos ?? [];
        foreach ($request->file('proof_photos', []) as $photo) {
            $proof[] = $photo->store('proof/'.$repair->id, 'public');
        }
        if ($data['status'] === 'completed' && ! $proof) {
            throw ValidationException::withMessages(['proof_photos' => 'Add at least one proof-of-work photo before completing this job.']);
        }
        unset($data['proof_photos']);

        $repair->fill($data);
        $repair->proof_photos = $proof;
        if ($data['status'] === 'on_my_way') {
            $repair->on_my_way_at = now();
        }
        if ($data['status'] === 'completed') {
            $repair->completed_at = now();
        }
        $repair->save();

        AppNotification::create([
            'organization_id' => $repair->organization_id,
            'user_id' => $repair->tenant_id,
            'title' => __('Repair update: ').str_replace('_', ' ', $data['status']),
            'body' => $repair->title,
            'type' => 'maintenance',
        ]);

        return back()->with('success', __('Job updated and the tenant has been notified.'));
    }

    public function rate(Request $request, MaintenanceRequest $repair): RedirectResponse
    {
        abort_unless(Auth::user()->role === 'tenant' && $repair->tenant_id === Auth::id(), 404);
        abort_unless($repair->status === 'completed', 422, __('Rate the job after it is completed.'));
        $data = $request->validate(['rating' => ['required', 'integer', 'between:1,5']]);
        $repair->update($data);

        return back()->with('success', __('Thank you. Your rating has been saved.'));
    }

    private function authorizeRepair(MaintenanceRequest $repair): void
    {
        $user = Auth::user();
        $allowed = match ($user->role) {
            'tenant' => $repair->tenant_id === $user->id,
            'maintainer' => $repair->maintainer_id === $user->id,
            'landlord' => $repair->unit->property->landlord_id === $user->id,
            'owner', 'staff', 'super_admin' => $repair->organization_id === $this->organizationId(),
            default => false,
        };
        abort_unless($allowed, 404);
    }

    private function triage(string $text): array
    {
        $text = strtolower($text);
        if (str_contains($text, 'gas') || str_contains($text, 'spark') || str_contains($text, 'burning') || str_contains($text, 'smoke')) {
            return ['urgent', 'Leave the area if you smell gas or see smoke. Do not operate electrical switches. Contact local emergency services when there is immediate danger.'];
        }
        if (str_contains($text, 'leak') || str_contains($text, 'water') || str_contains($text, 'flood')) {
            return ['high', 'If safe, close the nearest water isolation valve and move belongings away. Keep water clear of outlets and electrical devices.'];
        }
        if (str_contains($text, 'lock') || str_contains($text, 'window') || str_contains($text, 'security')) {
            return ['high', 'Keep the home secured where possible and avoid forcing damaged fittings. Tell the maintainer about any immediate security risk.'];
        }

        return ['normal', 'Keep the affected area clear and take another photo if the issue changes. Your maintainer will receive the details you provided.'];
    }
}
