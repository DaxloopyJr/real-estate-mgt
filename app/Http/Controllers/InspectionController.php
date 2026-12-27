<?php

namespace App\Http\Controllers;

use App\Models\Inspection;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class InspectionController extends Controller
{
    public function index(Request $request): View
    {
        $user = Auth::user();
        $query = Inspection::with('unit.property', 'lease.tenant')->latest('scheduled_at');
        match ($user->role) {
            'tenant' => $query->whereHas('lease', fn ($q) => $q->where('tenant_id', $user->id)),
            'maintainer' => $query->where('inspector_id', $user->id),
            'landlord' => $query->whereHas('unit.property', fn ($q) => $q->where('landlord_id', $user->id)),
            default => $query->where('organization_id', $this->organizationId()),
        };
        if ($request->filled('status')) $query->where('status', $request->string('status'));

        return view('inspections.index', [
            'inspections' => $query->get(),
            'units' => Unit::with('property', 'activeLease.tenant')->whereHas('property', fn ($q) => $q->where('organization_id', $this->organizationId()))->get(),
            'inspectors' => User::where('organization_id', $this->organizationId())->whereIn('role', ['staff', 'maintainer'])->where('is_active', true)->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'unit_id' => ['required', 'exists:units,id'], 'inspector_id' => ['nullable', 'exists:users,id'],
            'type' => ['required', 'in:move_in,move_out,routine,maintenance'], 'scheduled_at' => ['required', 'date'],
            'room_names' => ['required', 'string', 'max:500'], 'notes' => ['nullable', 'string', 'max:1500'],
        ]);
        $unit = Unit::with('activeLease')->whereKey($data['unit_id'])->whereHas('property', fn ($q) => $q->where('organization_id', $this->organizationId()))->firstOrFail();
        if ($data['inspector_id'] ?? null) abort_unless(User::whereKey($data['inspector_id'])->where('organization_id', $this->organizationId())->whereIn('role', ['staff', 'maintainer'])->exists(), 422);
        $rooms = collect(explode(',', $data['room_names']))->map(fn ($room) => trim($room))->filter()->mapWithKeys(fn ($room) => [$room => $data['notes'] ?? ''])->all();
        abort_if(empty($rooms), 422, __('Add at least one room or inspection area.'));
        $inspection = Inspection::create([
            'organization_id' => $this->organizationId(), 'unit_id' => $unit->id, 'lease_id' => $unit->activeLease?->id,
            'inspector_id' => $data['inspector_id'] ?? null, 'type' => $data['type'], 'scheduled_at' => $data['scheduled_at'], 'rooms' => $rooms, 'status' => 'scheduled',
        ]);
        $this->logActivity('inspection.created', 'Scheduled '.$inspection->type.' inspection', $inspection);

        return back()->with('success', __('Inspection scheduled.'));
    }

    public function update(Request $request, Inspection $inspection): RedirectResponse
    {
        $this->authorizeOrganization($inspection);
        $user = Auth::user();
        abort_unless($user->isManager() || ($user->role === 'maintainer' && $inspection->inspector_id === $user->id), 403);
        $data = $request->validate(['status' => ['required', 'in:scheduled,in_progress,completed,cancelled'], 'rooms' => ['required', 'array'], 'rooms.*' => ['nullable', 'string', 'max:1000']]);
        $inspection->update($data);
        $this->logActivity('inspection.updated', 'Updated inspection status to '.$data['status'], $inspection);

        return back()->with('success', __('Inspection record updated.'));
    }

    public function sign(Request $request, Inspection $inspection): RedirectResponse
    {
        $this->authorizeOrganization($inspection);
        abort_unless(Auth::user()->role === 'tenant' && $inspection->lease?->tenant_id === Auth::id(), 403);
        abort_if($inspection->signed_at, 422, __('This inspection is already signed.'));
        $data = $request->validate([
            'signer_name' => ['required', 'string', 'max:120'], 'consent' => ['accepted'],
            'rooms' => ['required', 'array'], 'rooms.*' => ['nullable', 'string', 'max:1000'],
        ]);
        $inspection->update(['rooms' => $data['rooms'], 'signer_name' => $data['signer_name'], 'status' => 'signed', 'signed_at' => now()]);

        return back()->with('success', __('Inspection notes and signature saved.'));
    }
}
