@php
    $propertyGallery = collect([$property->thumbnail_path, ...($property->photos ?? [])])->filter()->unique()->values();
    $fullLocation = collect([$property->address, $property->village, $property->ward, $property->district, $property->city, $property->region, $property->country])->filter()->join(', ');
@endphp
<div class="property-detail-summary">
    @if($propertyGallery->isNotEmpty())<div class="property-detail-gallery">@foreach($propertyGallery as $path)<img src="{{ route('public.media', $path) }}" alt="{{ $property->name }} {{ __('photo :number', ['number' => $loop->iteration]) }}" loading="lazy">@endforeach</div>@endif
    <dl class="detail-grid">
        <div class="detail-item"><dt>{{ __('Property name') }}</dt><dd>{{ $property->name }}</dd></div>
        <div class="detail-item"><dt>{{ __('Property type') }}</dt><dd>{{ $property->type }}</dd></div>
        <div class="detail-item"><dt>{{ __('Status') }}</dt><dd><span class="badge-status badge-{{ $property->status === 'active' ? 'active' : 'pending' }}">{{ __(ucfirst($property->status)) }}</span></dd></div>
        <div class="detail-item"><dt>{{ __('Listing') }}</dt><dd>{{ __(ucfirst($property->listing_type)) }}</dd></div>
        <div class="detail-item"><dt>{{ __('Full location') }}</dt><dd>{{ $fullLocation }}</dd></div>
        <div class="detail-item"><dt>{{ __('Nearby') }}</dt><dd>{{ $property->nearby ?: __('—') }}</dd></div>
        <div class="detail-item"><dt>{{ __('Latitude') }}</dt><dd class="mono">{{ $property->latitude ?? __('—') }}</dd></div>
        <div class="detail-item"><dt>{{ __('Longitude') }}</dt><dd class="mono">{{ $property->longitude ?? __('—') }}</dd></div>
        <div class="detail-item"><dt>{{ __('Rent price') }}</dt><dd>@money($property->rent_price ?? 0)</dd></div>
        <div class="detail-item"><dt>{{ __('Sale price') }}</dt><dd>@money($property->sale_price ?? 0)</dd></div>
        <div class="detail-item"><dt>{{ __('Total units') }}</dt><dd>{{ $property->units_count }}</dd></div>
        <div class="detail-item"><dt>{{ __('Occupied units') }}</dt><dd>{{ $property->occupied_units_count }}</dd></div>
        <div class="detail-item"><dt>{{ __('Occupancy') }}</dt><dd>{{ $property->units_count ? round($property->occupied_units_count / $property->units_count * 100) : 0 }}%</dd></div>
        <div class="detail-item"><dt>{{ __('Public website listing') }}</dt><dd>{{ $property->is_listed ? __('Visible') : __('Hidden') }}</dd></div>
        <div class="detail-item"><dt>{{ __('Home-page slider') }}</dt><dd>{{ $property->show_in_slider ? __('Included when active and listed') : __('Not included') }}</dd></div>
        <div class="detail-item"><dt>{{ __('Landlord') }}</dt><dd>{{ $property->landlord?->name ?: __('—') }}</dd></div>
        <div class="detail-item"><dt>{{ __('Created') }}</dt><dd>{{ $property->created_at->format('M j, Y H:i') }}</dd></div>
        <div class="detail-item"><dt>{{ __('Last updated') }}</dt><dd>{{ $property->updated_at->format('M j, Y H:i') }}</dd></div>
    </dl>
    <section class="mt-4"><h3 class="fs-6">{{ __('Description') }}</h3><div class="rich-text-content">{!! \App\Support\RichText::render($property->description) !!}</div></section>
    @if($property->amenities)<section class="mt-4"><h3 class="fs-6">{{ __('Amenities') }}</h3><ul class="detail-chip-list">@foreach($property->amenities as $amenity)<li>{{ $amenity }}</li>@endforeach</ul></section>@endif
    @if($property->advantages)<section class="mt-4"><h3 class="fs-6">{{ __('Advantages') }}</h3><ul class="detail-chip-list">@foreach($property->advantages as $advantage)<li>{{ $advantage }}</li>@endforeach</ul></section>@endif
</div>
