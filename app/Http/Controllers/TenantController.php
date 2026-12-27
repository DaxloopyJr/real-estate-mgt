<?php
namespace App\Http\Controllers;

use App\Models\Agreement;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\MaintenanceRequest;
use App\Models\Payment;
use App\Models\Property;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Illuminate\View\View;

class TenantController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorizeModule('tenants');
        $query = User::with(['leases' => fn ($q) => $q->latest('starts_on'), 'leases.unit.property'])
            ->where('organization_id', $this->organizationId())->where('role', 'tenant');
        if ($search = $request->string('search')->trim()->toString()) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%')->orWhere('phone', 'like', '%'.$search.'%')
                    ->orWhereHas('leases.unit', fn ($unit) => $unit->where('unit_number', 'like', '%'.$search.'%'));
            });
        }
        if ($request->query('contact') === 'active') $query->where('is_active', true);
        if ($request->query('contact') === 'inactive') $query->where('is_active', false);

        return view('tenants.index', [
            'tenants' => $query->orderBy('name')->paginate(18)->withQueryString(),
            'units' => Unit::with('property')->whereHas('property', fn ($q) => $q->where('organization_id', $this->organizationId()))->where('status', 'vacant')->orderBy('unit_number')->get(),
            'viewMode' => $request->query('view', 'table') === 'folder' ? 'folder' : 'table',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeModule('tenants');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:140'],
            'email' => ['required', 'email', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:50'],
            'unit_id' => ['required', 'exists:units,id'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after:starts_on'],
            'rent' => ['required', 'numeric', 'min:0'],
            'deposit' => ['required', 'numeric', 'min:0'],
            'password' => ['nullable', 'string', 'min:8'],
            'profile_photo' => ['nullable', 'image', 'max:4096'],
        ]);
        $unit = Unit::with('property')->whereHas('property', fn ($q) => $q->where('organization_id', $this->organizationId()))->findOrFail($data['unit_id']);
        abort_if($unit->leases()->where('status', 'active')->exists(), 422, __('This unit already has an active lease.'));

        DB::transaction(function () use ($data, $unit) {
            $tenant = User::create([
                'organization_id' => $this->organizationId(), 'name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'] ?? null,
                'role' => 'tenant', 'password' => $data['password'] ?? Str::random(32), 'email_verified_at' => now(), 'is_active' => true,
                'profile_photo_path' => request()->hasFile('profile_photo') ? request()->file('profile_photo')->store('tenants/'.$this->organizationId(), 'local') : null,
            ]);
            $lease = Lease::create([
                'organization_id' => $this->organizationId(), 'unit_id' => $unit->id, 'tenant_id' => $tenant->id,
                'landlord_id' => $unit->property->landlord_id, 'starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on'],
                'rent' => $data['rent'], 'deposit' => $data['deposit'], 'status' => 'active', 'renewal_token' => Str::random(64),
            ]);
            Agreement::create([
                'organization_id' => $this->organizationId(), 'lease_id' => $lease->id,
                'title' => __('Residential Lease — ').$unit->property->name.' '.$unit->unit_number,
                'body' => __('This agreement records the tenancy dates, rent, deposit, resident responsibilities, property care standards, and applicable local housing protections.'),
            ]);
            $unit->update(['status' => 'occupied']);
            $this->logActivity('tenant.created', 'Added tenant '.$tenant->name, $tenant);
            if (! isset($data['password'])) Password::sendResetLink(['email' => $tenant->email]);
        });

        return redirect()->route('tenants.index')->with('success', __('Tenant, lease, and agreement created.'));
    }

    public function show(User $tenant): View
    {
        abort_unless($tenant->role === 'tenant' && $tenant->organization_id === $this->organizationId(), 404);
        $this->authorizeModule('tenants');
        $tenant->load(['leases.unit.property', 'leases.invoices.payments', 'leases.agreement']);
        $leases = $tenant->leases->sortByDesc('starts_on')->values();

        return view('tenants.show', [
            'tenant' => $tenant,
            'leases' => $leases,
            'activeLease' => $leases->firstWhere('status', 'active'),
            'documents' => Document::where('organization_id', $this->organizationId())->where('user_id', $tenant->id)->latest()->get(),
            'repairs' => MaintenanceRequest::with('unit.property', 'maintainer')->where('tenant_id', $tenant->id)->latest()->get(),
            'payments' => Payment::with('invoice')->where('tenant_id', $tenant->id)->latest('paid_at')->get(),
            'invoices' => Invoice::with('lease.unit')->where('tenant_id', $tenant->id)->latest('issue_date')->get(),
        ]);
    }

    public function photo(User $tenant): BinaryFileResponse
    {
        abort_unless($tenant->role === 'tenant' && $tenant->organization_id === $this->organizationId(), 404);
        $this->authorizeModule('tenants');
        $path = $tenant->profile_photo_path;
        abort_unless($path && ! str_contains($path, '..'), 404);
        $disk = Storage::disk('local')->exists($path) ? Storage::disk('local') : Storage::disk('public');
        abort_unless($disk->exists($path), 404);
        abort_unless(str_starts_with($disk->mimeType($path) ?: '', 'image/'), 404);

        return response()->file($disk->path($path), [
            'Content-Type' => $disk->mimeType($path),
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function update(Request $request, User $tenant): RedirectResponse
    {
        abort_unless($tenant->role === 'tenant' && $tenant->organization_id === $this->organizationId(), 404);
        $this->authorizeModule('tenants');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:140'],
            'email' => ['required', 'email', 'unique:users,email,'.$tenant->id],
            'phone' => ['nullable', 'string', 'max:50'],
            'is_active' => ['nullable', 'boolean'],
            'profile_photo' => ['nullable', 'image', 'max:4096'],
        ]);
        $data['is_active'] = $request->boolean('is_active');
        unset($data['profile_photo']);
        $oldPhoto = $tenant->profile_photo_path;
        if ($request->hasFile('profile_photo')) {
            $data['profile_photo_path'] = $request->file('profile_photo')->store('tenants/'.$this->organizationId(), 'local');
        }
        $tenant->update($data);
        if (isset($data['profile_photo_path']) && $oldPhoto) {
            Storage::disk('local')->delete($oldPhoto);
            Storage::disk('public')->delete($oldPhoto);
        }
        $this->logActivity('tenant.updated', 'Updated tenant '.$tenant->name, $tenant);

        return back()->with('success', __('Tenant details updated.'));
    }

    public function destroy(User $tenant): RedirectResponse
    {
        abort_unless($tenant->role === 'tenant' && $tenant->organization_id === $this->organizationId(), 404);
        $this->authorizeModule('tenants');
        if ($tenant->leases()->exists()) {
            $tenant->update(['is_active' => false]);
            $this->logActivity('tenant.deactivated', 'Deactivated tenant '.$tenant->name.' to preserve tenancy history', $tenant);
            return redirect()->route('tenants.index')->with('success', __('Tenant deactivated; financial and lease history has been preserved.'));
        }
        $this->logActivity('tenant.deleted', 'Deleted tenant '.$tenant->name, $tenant);
        $tenant->delete();

        return redirect()->route('tenants.index')->with('success', __('Tenant deleted.'));
    }
}
