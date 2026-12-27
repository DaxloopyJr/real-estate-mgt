<?php

namespace App\Http\Controllers;

use App\Models\Inspection;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\MaintenanceRequest;
use App\Models\PreventiveMaintenance;
use App\Models\Property;
use App\Models\User;
use App\Support\Currency;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class OperationsController extends Controller
{
    public function maintainers(): View
    {
        $maintainers = User::where('organization_id', $this->organizationId())->where('role', 'maintainer')->orderBy('name')->get();
        $maintainers->each(function ($maintainer) {
            $jobs = MaintenanceRequest::where('maintainer_id', $maintainer->id);
            $maintainer->open_jobs = (clone $jobs)->whereNot('status', 'completed')->count();
            $maintainer->completed_jobs = (clone $jobs)->where('status', 'completed')->count();
            $maintainer->average_rating = (clone $jobs)->whereNotNull('rating')->avg('rating');
            $maintainer->assigned_properties = Property::whereHas('units.maintenanceRequests', fn ($q) => $q->where('maintainer_id', $maintainer->id))->pluck('name');
        });

        return view('operations.maintainers', compact('maintainers'));
    }

    public function storeMaintainer(Request $request): RedirectResponse
    {
        $data = $request->validate($this->maintainerRules());
        $uploads = $this->storeMaintainerUploads($request);

        try {
            $maintainer = DB::transaction(function () use ($data, $uploads) {
                $attributes = $this->maintainerAttributes($data);

                return User::create($attributes + $uploads['attributes'] + [
                    'organization_id' => $this->organizationId(), 'email' => strtolower($data['email']),
                    'role' => 'maintainer', 'password' => $data['password'] ?? Str::random(32),
                    'is_active' => true, 'email_verified_at' => now(),
                ]);
            });
        } catch (Throwable $exception) {
            $this->deleteMaintainerUploads($uploads['paths']);
            throw $exception;
        }

        if (empty($data['password'])) Password::sendResetLink(['email' => $maintainer->email]);
        $this->logActivity('maintainer.created', __('Added maintainer :name', ['name' => $maintainer->name]), $maintainer);

        return back()->with('success', __('Maintainer added and account access prepared.'));
    }

    public function updateMaintainer(Request $request, User $maintainer): RedirectResponse
    {
        $this->authorizeMaintainer($maintainer);
        $data = $request->validate($this->maintainerRules($maintainer));
        $uploads = $this->storeMaintainerUploads($request);
        $oldPhoto = $maintainer->profile_photo_path;

        try {
            DB::transaction(function () use ($data, $uploads, $maintainer) {
                $attributes = $this->maintainerAttributes($data);
                if (blank($data['national_id'] ?? null)) unset($attributes['national_id']);
                $attributes['email'] = strtolower($data['email']);
                $attributes['is_active'] = request()->boolean('is_active');
                if (isset($uploads['attributes']['profile_photo_path'])) {
                    $attributes['profile_photo_path'] = $uploads['attributes']['profile_photo_path'];
                }
                if (! empty($uploads['attributes']['kyc_documents'])) {
                    $attributes['kyc_documents'] = array_merge(
                        $maintainer->kyc_documents ?? [], $uploads['attributes']['kyc_documents']
                    );
                }
                $maintainer->update($attributes);
            });
        } catch (Throwable $exception) {
            $this->deleteMaintainerUploads($uploads['paths']);
            throw $exception;
        }

        if (isset($uploads['attributes']['profile_photo_path']) && $oldPhoto) {
            Storage::disk('local')->delete($oldPhoto);
        }
        $this->logActivity('maintainer.updated', __('Updated maintainer :name', ['name' => $maintainer->name]), $maintainer);

        return back()->with('success', __('Maintainer details updated.'));
    }

    public function maintainerPhoto(User $maintainer): BinaryFileResponse
    {
        $this->authorizeMaintainer($maintainer);
        $path = $maintainer->profile_photo_path;
        abort_unless($path && str_starts_with($path, 'maintainers/'.$this->organizationId().'/'), 404);
        abort_unless(Storage::disk('local')->exists($path), 404);
        $mime = Storage::disk('local')->mimeType($path);
        abort_unless(in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true), 404);

        return response()->file(Storage::disk('local')->path($path), [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function downloadMaintainerDocument(User $maintainer, int $document): StreamedResponse
    {
        $this->authorizeMaintainer($maintainer);
        $record = $maintainer->kyc_documents[$document] ?? null;
        abort_unless(is_array($record) && isset($record['path']), 404);
        abort_unless(str_starts_with($record['path'], 'maintainer-kyc/'.$this->organizationId().'/'), 404);
        abort_unless(Storage::disk('local')->exists($record['path']), 404);

        return Storage::disk('local')->download(
            $record['path'], basename($record['original_name'] ?? __('maintainer-document'))
        );
    }

    public function calendar(Request $request): View
    {
        $month = $request->query('month', today()->format('Y-m'));
        try { $start = Carbon::createFromFormat('Y-m', $month)->startOfMonth(); } catch (\Throwable) { $start = today()->startOfMonth(); }
        $end = $start->copy()->endOfMonth(); $orgId = $this->organizationId();
        $events = collect();
        Lease::with('tenant', 'unit.property')->where('organization_id', $orgId)->whereBetween('ends_on', [$start, $end])->get()->each(fn ($lease) => $events->push(['date' => $lease->ends_on->toDateString(), 'type' => __('Lease expiry'), 'title' => $lease->unit->property->name.' '.$lease->unit->unit_number, 'detail' => $lease->tenant->name, 'url' => route('leases.index')]));
        Invoice::with('tenant', 'lease.unit')->where('organization_id', $orgId)->where('status', '!=', 'paid')->whereBetween('due_date', [$start, $end])->get()->each(fn ($invoice) => $events->push(['date' => $invoice->due_date->toDateString(), 'type' => __('Invoice due'), 'title' => $invoice->number, 'detail' => $invoice->tenant->name.' · '.Currency::format($invoice->balance()), 'url' => route('invoices.show', $invoice)]));
        Inspection::with('unit.property')->where('organization_id', $orgId)->whereBetween('scheduled_at', [$start, $end])->get()->each(fn ($inspection) => $events->push(['date' => $inspection->scheduled_at->toDateString(), 'type' => __('Inspection'), 'title' => ucfirst(str_replace('_', ' ', $inspection->type)), 'detail' => $inspection->unit->property->name.' '.$inspection->unit->unit_number.' · '.$inspection->scheduled_at->format('H:i'), 'url' => route('inspections.index')]));
        MaintenanceRequest::with('unit.property')->where('organization_id', $orgId)->whereNotNull('preferred_visit_at')->whereBetween('preferred_visit_at', [$start, $end])->get()->each(fn ($repair) => $events->push(['date' => $repair->preferred_visit_at->toDateString(), 'type' => __('Repair visit'), 'title' => $repair->title, 'detail' => $repair->unit->property->name.' '.$repair->unit->unit_number, 'url' => route('repairs.show', $repair)]));
        PreventiveMaintenance::with('unit.property')->where('organization_id', $orgId)->whereBetween('next_run_on', [$start, $end])->get()->each(fn ($task) => $events->push(['date' => $task->next_run_on->toDateString(), 'type' => __('Preventive task'), 'title' => $task->title, 'detail' => $task->unit->property->name.' '.$task->unit->unit_number, 'url' => route('repairs.index')]));
        $calendarStart = $start->copy()->startOfWeek(Carbon::MONDAY); $calendarEnd = $end->copy()->endOfWeek(Carbon::SUNDAY);
        $days = collect(); for ($date = $calendarStart->copy(); $date->lte($calendarEnd); $date->addDay()) $days->push($date->copy());

        return view('operations.calendar', ['start' => $start, 'days' => $days, 'events' => $events->sortBy('date')->values(), 'eventsByDate' => $events->groupBy('date')]);
    }

    private function maintainerRules(?User $maintainer = null): array
    {
        return [
            'name' => ['required', 'string', 'max:140'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($maintainer?->id)],
            'phone' => ['nullable', 'string', 'max:50'],
            'password' => [$maintainer ? 'nullable' : 'nullable', 'string', 'min:8'],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'national_id' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:190'],
            'city' => ['nullable', 'string', 'max:100'],
            'country' => ['nullable', 'string', 'size:2'],
            'region' => ['nullable', 'string', 'max:100'],
            'district' => ['nullable', 'string', 'max:100'],
            'ward' => ['nullable', 'string', 'max:100'],
            'village' => ['nullable', 'string', 'max:100'],
            'emergency_contact_name' => ['nullable', 'string', 'max:140'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:50'],
            'specialization' => ['nullable', 'string', 'max:140'],
            'years_experience' => ['nullable', 'integer', 'min:0', 'max:80'],
            'is_active' => ['nullable', 'boolean'],
            'profile_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'identity_document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'address_document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'certification_document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ];
    }

    private function maintainerAttributes(array $data): array
    {
        $attributes = Arr::only($data, [
            'name', 'phone', 'date_of_birth', 'national_id', 'address', 'city', 'country',
            'region', 'district', 'ward', 'village', 'emergency_contact_name',
            'emergency_contact_phone', 'specialization', 'years_experience',
        ]);
        if (isset($attributes['country'])) $attributes['country'] = strtoupper($attributes['country']);

        return $attributes;
    }

    private function storeMaintainerUploads(Request $request): array
    {
        $attributes = [];
        $paths = [];
        if ($request->hasFile('profile_photo')) {
            $path = $request->file('profile_photo')->store('maintainers/'.$this->organizationId(), 'local');
            $attributes['profile_photo_path'] = $path;
            $paths[] = ['disk' => 'local', 'path' => $path];
        }

        $documents = [];
        foreach ([
            'identity_document' => __('Identity document'),
            'address_document' => __('Proof of address'),
            'certification_document' => __('Professional certification'),
        ] as $field => $label) {
            if (! $request->hasFile($field)) continue;
            $file = $request->file($field);
            $path = $file->store('maintainer-kyc/'.$this->organizationId().'/'.strtolower((string) Str::ulid()), 'local');
            $paths[] = ['disk' => 'local', 'path' => $path];
            $documents[] = [
                'type' => $field, 'label' => $label, 'path' => $path,
                'original_name' => $file->getClientOriginalName(),
            ];
        }
        if ($documents) $attributes['kyc_documents'] = $documents;

        return ['attributes' => $attributes, 'paths' => $paths];
    }

    private function deleteMaintainerUploads(array $paths): void
    {
        foreach ($paths as $file) Storage::disk($file['disk'])->delete($file['path']);
    }

    private function authorizeMaintainer(User $maintainer): void
    {
        abort_unless($maintainer->role === 'maintainer' && $maintainer->organization_id === $this->organizationId(), 404);
        $this->authorizeModule('maintenance');
    }
}
