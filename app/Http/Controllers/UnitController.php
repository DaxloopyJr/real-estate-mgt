<?php
namespace App\Http\Controllers;

use App\Models\Property;
use App\Models\Unit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UnitController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorizeModule('properties');
        $query = Unit::with('property', 'activeLease.tenant')->whereHas('property', fn ($q) => $q->where('organization_id', $this->organizationId()));
        if ($search = $request->string('search')->trim()->toString()) {
            $query->where(fn ($q) => $q->where('unit_number', 'like', '%'.$search.'%')->orWhereHas('property', fn ($p) => $p->where('name', 'like', '%'.$search.'%')));
        }
        if ($request->filled('status')) $query->where('status', $request->query('status'));
        if ($request->filled('property_id')) $query->where('property_id', $request->integer('property_id'));

        return view('units.index', [
            'units' => $query->orderBy('unit_number')->paginate(20)->withQueryString(),
            'properties' => Property::where('organization_id', $this->organizationId())->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeModule('properties');
        $data = $this->validatedUnit($request);
        $property = Property::where('organization_id', $this->organizationId())->findOrFail($data['property_id']);
        abort_if(Unit::where('property_id', $property->id)->where('unit_number', $data['unit_number'])->exists(), 422, __('That unit number already exists in this property.'));
        $unit = Unit::create($data);
        $this->logActivity('unit.created', 'Added unit '.$unit->unit_number.' to '.$property->name, $unit);

        return back()->with('success', __('Unit added.'));
    }

    public function update(Request $request, Unit $unit): RedirectResponse
    {
        $this->authorizeUnit($unit);
        $this->authorizeModule('properties');
        $data = $this->validatedUnit($request, $unit->id);
        if ($unit->activeLease()->exists()) {
            abort_if((int) $data['property_id'] !== $unit->property_id || $data['status'] !== 'occupied', 422, __('A unit with an active lease must remain occupied in its current property. End the lease before moving or changing its availability.'));
        }
        abort_if(Unit::where('property_id', $data['property_id'])->where('unit_number', $data['unit_number'])->whereKeyNot($unit->id)->exists(), 422, __('That unit number already exists in this property.'));
        $unit->update($data);
        $this->logActivity('unit.updated', 'Updated unit '.$unit->unit_number, $unit);

        return back()->with('success', __('Unit updated.'));
    }

    public function destroy(Unit $unit): RedirectResponse
    {
        $this->authorizeUnit($unit);
        $this->authorizeModule('properties');
        abort_if($unit->leases()->exists(), 422, __('This unit has tenancy history and cannot be deleted. Mark it vacant instead.'));
        $this->logActivity('unit.deleted', 'Deleted unit '.$unit->unit_number, $unit);
        $unit->delete();

        return back()->with('success', __('Unit deleted.'));
    }

    private function validatedUnit(Request $request, ?int $unitId = null): array
    {
        $data = $request->validate([
            'property_id' => ['required', 'exists:properties,id'],
            'unit_number' => ['required', 'string', 'max:60'],
            'floor' => ['nullable', 'string', 'max:30'],
            'bedrooms' => ['required', 'integer', 'min:0', 'max:30'],
            'kitchens' => ['required', 'integer', 'min:0', 'max:30'],
            'bathrooms' => ['required', 'integer', 'min:1', 'max:30'],
            'rent' => ['required', 'numeric', 'min:0'],
            'rent_type' => ['required', 'in:monthly,annually,custom'],
            'rent_duration' => ['nullable', 'integer', 'min:1', 'max:360', 'required_if:rent_type,custom'],
            'deposit_type' => ['required', 'in:fixed,percentage'],
            'deposit' => ['required', 'numeric', 'min:0'],
            'late_fee_type' => ['required', 'in:percentage,fixed'],
            'late_fee_amount' => ['required', 'numeric', 'min:0'],
            'incident_receipt_amount' => ['nullable', 'numeric', 'min:0'],
            'status' => ['required', 'in:vacant,occupied,maintenance'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        Property::where('organization_id', $this->organizationId())->findOrFail($data['property_id']);
        $data['incident_receipt_amount'] ??= 0;
        if ($data['deposit_type'] === 'percentage') $data['deposit'] = round($data['rent'] * $data['deposit'] / 100, 2);

        return $data;
    }

    private function authorizeUnit(Unit $unit): void
    {
        abort_unless($unit->property()->where('organization_id', $this->organizationId())->exists(), 404);
    }
}
