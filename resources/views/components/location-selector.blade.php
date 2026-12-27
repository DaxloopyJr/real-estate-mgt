@props([
    'selected' => [],
    'legacy' => [],
    'prefix' => 'location',
])

@php
    $selectedRegion = old('region_id', $selected['region_id'] ?? null);
    $selectedDistrict = old('district_id', $selected['district_id'] ?? null);
    $selectedWard = old('ward_id', $selected['ward_id'] ?? null);
    $selectedVillage = old('village_id', $selected['village_id'] ?? null);
    $regions = \App\Models\Region::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']);
    $districts = $selectedRegion ? \App\Models\District::query()->where('region_id', $selectedRegion)->where('is_active', true)->orderBy('name')->get(['id', 'name']) : collect();
    $wards = $selectedDistrict ? \App\Models\Ward::query()->where('district_id', $selectedDistrict)->where('is_active', true)->orderBy('name')->get(['id', 'name']) : collect();
    $villages = $selectedWard ? \App\Models\Village::query()->where('ward_id', $selectedWard)->where('is_active', true)->orderBy('name')->get(['id', 'name']) : collect();
@endphp

<div class="row g-3 location-selector" data-location-selector data-endpoint="{{ route('locations.children') }}">
    @foreach([
        'region' => [__('Region'), $regions, $selectedRegion, null],
        'district' => [__('District'), $districts, $selectedDistrict, $selectedRegion],
        'ward' => [__('Ward'), $wards, $selectedWard, $selectedDistrict],
        'village' => [__('Village'), $villages, $selectedVillage, $selectedWard],
    ] as $level => [$label, $options, $value, $parent])
        <div class="col-md-6 col-xl-3">
            <label class="form-label" for="{{ $prefix }}-{{ $level }}">{{ __($label) }}</label>
            <select
                class="form-select @error($level.'_id') is-invalid @enderror"
                id="{{ $prefix }}-{{ $level }}"
                name="{{ $level }}_id"
                data-location-level="{{ $level }}"
                @if($level !== 'region' && ! $parent) disabled @endif
            >
                <option value="">{{ __('Select :location', ['location' => strtolower($label)]) }}</option>
                @foreach($options as $option)
                    <option value="{{ $option->id }}" @selected((string) $value === (string) $option->id)>{{ $option->name }}</option>
                @endforeach
            </select>
            <input type="hidden" name="{{ $level }}" value="{{ old($level, $legacy[$level] ?? '') }}" data-location-name="{{ $level }}">
            @if(! $value && old($level, $legacy[$level] ?? ''))
                <div class="form-text">{{ __('Saved entry: :entry. Select a directory record to link it.', ['entry' => old($level, $legacy[$level] ?? '')]) }}</div>
            @endif
            @error($level.'_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
    @endforeach
    <div class="col-12">
        <p class="form-text mb-0" data-location-status aria-live="polite">{{ __('Select a region to load its districts, then continue down the hierarchy.') }}</p>
    </div>
</div>
