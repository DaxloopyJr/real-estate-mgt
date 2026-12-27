<?php
namespace App\Http\Controllers;

use App\Models\District;
use App\Models\MasterData;
use App\Models\Property;
use App\Models\Region;
use App\Models\Unit;
use App\Models\Village;
use App\Models\Ward;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PropertyController extends Controller
{
    public function index(Request $request): View
    {
        $user = Auth::user();
        $query = Property::with('landlord')->withCount(['units', 'units as occupied_units_count' => fn ($q) => $q->where('status', 'occupied')]);
        $user->role === 'landlord' ? $query->where('landlord_id', $user->id) : $query->where('organization_id', $this->organizationId());
        if ($search = $request->string('search')->trim()->toString()) {
            $query->where(fn ($q) => $q->where('name', 'like', '%'.$search.'%')->orWhere('address', 'like', '%'.$search.'%')->orWhere('city', 'like', '%'.$search.'%'));
        }
        if ($request->filled('status')) $query->where('status', $request->query('status'));
        if ($user->isManager()) $this->authorizeModule('properties');
        $masterData = MasterData::where('organization_id', $this->organizationId())->where('is_active', true)->orderBy('name')->get()->groupBy('type');

        return view('properties.index', [
            'properties' => $query->latest()->paginate(12)->withQueryString(),
            'viewMode' => $request->query('view', 'folder') === 'table' ? 'table' : 'folder',
            'masterData' => $masterData,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeModule('properties');
        $data = $this->validateProperty($request);
        $property = DB::transaction(function () use ($request, $data) {
            $slug = Str::slug($data['name']);
            if (Property::where('organization_id', $this->organizationId())->where('slug', $slug)->exists()) $slug .= '-'.Str::lower(Str::random(4));
            $photos = [];
            foreach ($request->file('images', []) as $image) $photos[] = $image->store('properties/'.$this->organizationId(), 'public');
            $thumbnail = $request->file('thumbnail')?->store('properties/'.$this->organizationId(), 'public');
            $propertyData = Arr::except($data, ['images', 'thumbnail', 'units']);
            $propertyData['is_listed'] = $request->boolean('is_listed');
            $propertyData['show_in_slider'] = $request->boolean('show_in_slider');
            $property = Property::create($propertyData + [
                'organization_id' => $this->organizationId(), 'slug' => $slug,
                'thumbnail_path' => $thumbnail, 'photos' => $photos,
                'amenities' => $data['amenities'] ?? [], 'advantages' => $data['advantages'] ?? [],
            ]);
            foreach ($data['units'] ?? [] as $unitData) {
                $unitData['deposit'] = $unitData['deposit_type'] === 'percentage'
                    ? round($unitData['rent'] * $unitData['deposit'] / 100, 2) : $unitData['deposit'];
                $unitData['incident_receipt_amount'] ??= 0;
                $unitData['status'] = 'vacant';
                $property->units()->create($unitData);
            }
            $this->logActivity('property.created', 'Added property '.$property->name, $property);

            return $property;
        });

        return redirect()->route('properties.index')->with('success', $property->name.' and its selected details have been added.');
    }

    public function edit(Property $property): View
    {
        $this->authorizeOrganization($property);
        $this->authorizeModule('properties');
        $property->load('units');
        $selectedLocation = $this->selectedLocation($property);

        return view('properties.edit', [
            'property' => $property,
            'selectedLocation' => $selectedLocation,
            'legacyLocation' => $property->only(['region', 'district', 'ward', 'village']),
            'masterData' => MasterData::where('organization_id', $this->organizationId())->where('is_active', true)->orderBy('name')->get()->groupBy('type'),
        ]);
    }

    public function update(Request $request, Property $property): RedirectResponse
    {
        $this->authorizeOrganization($property);
        $this->authorizeModule('properties');
        $data = $this->validateProperty($request, false);
        $photos = $property->photos ?? [];
        foreach ($request->file('images', []) as $image) $photos[] = $image->store('properties/'.$this->organizationId(), 'public');
        $data['photos'] = $photos;
        $oldThumbnail = $property->thumbnail_path;
        if ($request->hasFile('thumbnail')) $data['thumbnail_path'] = $request->file('thumbnail')->store('properties/'.$this->organizationId(), 'public');
        $data['is_listed'] = $request->boolean('is_listed');
        $data['show_in_slider'] = $request->boolean('show_in_slider');
        $property->update(Arr::except($data, ['images', 'thumbnail', 'units']));
        if (isset($data['thumbnail_path']) && $oldThumbnail) Storage::disk('public')->delete($oldThumbnail);
        $this->logActivity('property.updated', 'Updated property '.$property->name, $property);

        return redirect()->route('properties.index')->with('success', __('Property updated.'));
    }

    public function destroy(Property $property): RedirectResponse
    {
        $this->authorizeOrganization($property);
        $this->authorizeModule('properties');
        abort_if($property->units()->whereHas('leases')->exists(), 422, __('This property has tenancy history and cannot be deleted. Mark it inactive instead.'));
        $this->logActivity('property.deleted', 'Deleted property '.$property->name, $property);
        $property->delete();

        return redirect()->route('properties.index')->with('success', __('Property deleted.'));
    }

    public function bulkUnits(Request $request, Property $property): RedirectResponse
    {
        $this->authorizeOrganization($property);
        $this->authorizeModule('properties');
        $data = $request->validate([
            'start_floor' => ['required', 'integer', 'min:0', 'max:200'], 'floor_count' => ['required', 'integer', 'min:1', 'max:100'],
            'units_per_floor' => ['required', 'integer', 'min:1', 'max:100'], 'prefix' => ['nullable', 'string', 'max:8'],
            'bedrooms' => ['required', 'integer', 'min:0', 'max:30'], 'bathrooms' => ['required', 'integer', 'min:1', 'max:30'],
            'rent' => ['required', 'numeric', 'min:0'], 'deposit' => ['required', 'numeric', 'min:0'],
        ]);
        abort_if($data['floor_count'] * $data['units_per_floor'] > 500, 422, __('Create no more than 500 units at once.'));
        $rows = [];
        for ($floor = 0; $floor < $data['floor_count']; $floor++) {
            for ($unit = 1; $unit <= $data['units_per_floor']; $unit++) {
                $floorNumber = $data['start_floor'] + $floor;
                $rows[] = ['property_id' => $property->id, 'unit_number' => ($data['prefix'] ?? '').$floorNumber.str_pad((string) $unit, 2, '0', STR_PAD_LEFT),
                    'floor' => (string) $floorNumber, 'bedrooms' => $data['bedrooms'], 'bathrooms' => $data['bathrooms'], 'rent' => $data['rent'],
                    'deposit' => $data['deposit'], 'status' => 'vacant', 'created_at' => now(), 'updated_at' => now()];
            }
        }
        $before = Unit::where('property_id', $property->id)->count();
        Unit::insertOrIgnore($rows);
        $created = Unit::where('property_id', $property->id)->count() - $before;
        $this->logActivity('units.bulk_created', 'Bulk-created '.$created.' units for '.$property->name, $property);

        return back()->with('success', $created.' units created; existing unit numbers were left unchanged.');
    }

    public function descriptionDraft(Request $request): JsonResponse
    {
        $this->authorizeModule('properties');
        $data = $request->validate(['name' => ['required', 'string', 'max:140'], 'type' => ['required', 'string', 'max:80'], 'city' => ['required', 'string', 'max:100']]);

        return response()->json(['description' => $data['name'].' offers thoughtfully managed '.$data['type'].' homes in '.$data['city'].'. Residents benefit from clear communication, convenient online rent payments, and responsive maintenance. Add your specific amenities, transport links, and viewing details to complete this draft.', 'mode' => 'template']);
    }

    private function validateProperty(Request $request, bool $withUnits = true): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:140'], 'type' => ['required', 'string', 'max:80'],
            'status' => ['required', 'in:active,inactive,maintenance'],
            'thumbnail' => ['nullable', 'image', 'max:8192'], 'images' => ['nullable', 'array', 'max:12'], 'images.*' => ['image', 'max:8192'],
            'description' => ['nullable', 'string', 'max:10000'], 'address' => ['required', 'string', 'max:180'],
            'region_id' => ['nullable', 'integer', 'exists:regions,id'],
            'district_id' => ['nullable', 'integer', 'exists:districts,id'],
            'ward_id' => ['nullable', 'integer', 'exists:wards,id'],
            'village_id' => ['nullable', 'integer', 'exists:villages,id'],
            'region' => ['nullable', 'string', 'max:120'], 'district' => ['nullable', 'string', 'max:120'], 'ward' => ['nullable', 'string', 'max:120'],
            'village' => ['nullable', 'string', 'max:120'], 'nearby' => ['nullable', 'string', 'max:180'],
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:-180,180'],
            'city' => ['required', 'string', 'max:100'], 'country' => ['required', 'string', 'size:2'],
            'listing_type' => ['required', 'in:rent,sale,both'], 'rent_price' => ['nullable', 'numeric', 'min:0'], 'sale_price' => ['nullable', 'numeric', 'min:0'],
            'is_listed' => ['nullable', 'boolean'], 'show_in_slider' => ['nullable', 'boolean'],
            'amenities' => ['nullable', 'array'], 'amenities.*' => ['string', 'max:120'],
            'advantages' => ['nullable', 'array'], 'advantages.*' => ['string', 'max:120'],
        ];
        if ($withUnits) {
            $rules = $rules + [
                'units' => ['nullable', 'array', 'max:500'], 'units.*.unit_number' => ['required', 'string', 'max:60'],
                'units.*.floor' => ['nullable', 'string', 'max:30'], 'units.*.bedrooms' => ['required', 'integer', 'min:0', 'max:30'],
                'units.*.kitchens' => ['required', 'integer', 'min:0', 'max:30'], 'units.*.bathrooms' => ['required', 'integer', 'min:1', 'max:30'],
                'units.*.rent' => ['required', 'numeric', 'min:0'], 'units.*.rent_type' => ['required', 'in:monthly,annually,custom'],
                'units.*.rent_duration' => ['nullable', 'integer', 'min:1', 'max:360'], 'units.*.deposit_type' => ['required', 'in:fixed,percentage'],
                'units.*.deposit' => ['required', 'numeric', 'min:0'], 'units.*.late_fee_type' => ['required', 'in:percentage,fixed'],
                'units.*.late_fee_amount' => ['required', 'numeric', 'min:0'], 'units.*.incident_receipt_amount' => ['nullable', 'numeric', 'min:0'],
                'units.*.notes' => ['nullable', 'string', 'max:2000'],
            ];
        }

        return $this->synchronizeLocation($request->validate($rules));
    }

    private function synchronizeLocation(array $data): array
    {
        $region = ! empty($data['region_id']) ? Region::find($data['region_id']) : null;
        $district = ! empty($data['district_id']) ? District::find($data['district_id']) : null;
        $ward = ! empty($data['ward_id']) ? Ward::find($data['ward_id']) : null;
        $village = ! empty($data['village_id']) ? Village::find($data['village_id']) : null;

        if ($district && (! $region || (int) $district->region_id !== (int) $region->id)) {
            throw ValidationException::withMessages(['district_id' => 'The selected district does not belong to the selected region.']);
        }
        if ($ward && (! $district || (int) $ward->district_id !== (int) $district->id)) {
            throw ValidationException::withMessages(['ward_id' => 'The selected ward does not belong to the selected district.']);
        }
        if ($village && (! $ward || (int) $village->ward_id !== (int) $ward->id)) {
            throw ValidationException::withMessages(['village_id' => 'The selected village does not belong to the selected ward.']);
        }

        $data['region_id'] = $region?->id;
        $data['district_id'] = $district?->id;
        $data['ward_id'] = $ward?->id;
        $data['village_id'] = $village?->id;

        if ($region) {
            $data['region'] = $region->name;
            $data['district'] = $district?->name ?? ($data['district'] ?? null);
            $data['ward'] = $ward?->name ?? ($data['ward'] ?? null);
            $data['village'] = $village?->name ?? ($data['village'] ?? null);
        }

        return $data;
    }

    private function selectedLocation(Property $property): array
    {
        $regionId = $property->region_id;
        if (! $regionId && $property->region) {
            $regionId = Region::where('name', $property->region)->value('id');
        }

        $districtId = $property->district_id;
        if (! $districtId && $regionId && $property->district) {
            $districtId = District::where('region_id', $regionId)->where('name', $property->district)->value('id');
        }

        $wardId = $property->ward_id;
        if (! $wardId && $districtId && $property->ward) {
            $wardId = Ward::where('district_id', $districtId)->where('name', $property->ward)->value('id');
        }

        $villageId = $property->village_id;
        if (! $villageId && $wardId && $property->village) {
            $villageId = Village::where('ward_id', $wardId)->where('name', $property->village)->value('id');
        }

        return [
            'region_id' => $regionId,
            'district_id' => $districtId,
            'ward_id' => $wardId,
            'village_id' => $villageId,
        ];
    }
}
