@php
    $brandName = \App\Support\Brand::name($website);
    $websiteSettings = $website?->settings ?? [];
    $brandTagline = (app()->getLocale() === 'sw' ? ($websiteSettings['brand_tagline_sw'] ?? null) : null)
        ?: ($websiteSettings['brand_tagline'] ?? __('Property, together.'));
    $brandLogo = $website?->logo_path ? route('public.media', $website->logo_path) : '/icon-192.png';
    $fallbackImages = ['/images/landing/residence.webp', '/images/landing/courtyard-960.webp', '/images/landing/interior.webp'];
    $heroImage = $banner?->image_path ? route('public.media', $banner->image_path) : '/images/landing/courtyard-1920.webp';
    $heroSlides = $sliderProperties->map(fn ($property) => [
        'image' => route('public.media', $property->slider_image),
        'name' => $property->name,
        'meta' => collect([$property->type, $property->city, $property->region])->filter()->join(' · '),
    ])->values();
    $usingPropertySlider = $heroSlides->isNotEmpty();
    if (! $usingPropertySlider) {
        $heroSlides = collect([['image' => $heroImage, 'name' => $banner?->localized('title') ?? __('Managed homes and welcoming shared spaces'), 'meta' => '']]);
    }
    $experience = $sections->first();
    $experienceImage = $experience?->image_path ? route('public.media', $experience->image_path) : '/images/landing/interior.webp';
    $footerText = (app()->getLocale() === 'sw' ? ($websiteSettings['footer_text_sw'] ?? null) : null)
        ?: ($websiteSettings['footer_text'] ?? __('Homes and property operations, connected with care.'));
    $footerCredit = (app()->getLocale() === 'sw' ? ($websiteSettings['footer_credit_sw'] ?? null) : null)
        ?: ($websiteSettings['footer_credit'] ?? $brandName);
@endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#54453F">
    <meta name="description" content="{{ __('Explore available homes, compare units, check lease-date availability, and apply online.') }}">
    <title>{{ $brandName }} · {{ __('Homes with responsive support') }}</title>
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="icon" href="/favicon.png" type="image/png">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <x-javascript-translations :organization="$website" />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="public-site">
<a class="skip-link" href="#public-main">{{ __('Skip to content') }}</a>
<header class="public-header">
    <a class="public-brand" href="{{ route('home') }}" aria-label="{{ $brandName }} {{ __('home') }}">
        <img src="{{ $brandLogo }}" alt="{{ $brandName }}" width="40" height="40">
        <span><strong>{{ $brandName }}</strong><small>{{ $brandTagline }}</small></span>
    </a>
    <nav class="public-desktop-nav" aria-label="{{ __('Website navigation') }}">
        <a href="#properties">{{ __('Properties') }}</a>
        <a href="#experience">{{ __('Resident experience') }}</a>
        <a href="#journal">{{ __('Journal') }}</a>
        @foreach($publicPages->take(1) as $publicPage)<a href="{{ route('public.pages.show', $publicPage) }}">{{ $publicPage->title }}</a>@endforeach
    </nav>
    <div class="public-header-actions">
        <x-language-switcher compact />
        @auth
            <a class="public-signin" href="{{ route('dashboard') }}">{{ __('Open workspace') }} <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a>
        @else
            <a class="public-signin" href="{{ route('login') }}">{{ __('Sign in') }} <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a>
        @endauth
        <button class="public-menu-button" type="button" data-bs-toggle="offcanvas" data-bs-target="#publicMenu" aria-controls="publicMenu" aria-label="{{ __('Open website navigation') }}"><i class="bi bi-list" aria-hidden="true"></i></button>
    </div>
</header>

<div class="offcanvas offcanvas-end public-drawer" tabindex="-1" id="publicMenu" aria-labelledby="publicMenuLabel">
    <div class="offcanvas-header">
        <strong id="publicMenuLabel">{{ __('Explore :brand', ['brand' => $brandName]) }}</strong>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ __('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <nav aria-label="{{ __('Mobile website navigation') }}">
            <a href="#properties" data-bs-dismiss="offcanvas">{{ __('Properties') }} <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
            <a href="#experience" data-bs-dismiss="offcanvas">{{ __('Resident experience') }} <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
            <a href="#journal" data-bs-dismiss="offcanvas">{{ __('Journal') }} <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
            @foreach($publicPages as $publicPage)<a href="{{ route('public.pages.show', $publicPage) }}">{{ $publicPage->title }} <i class="bi bi-arrow-right" aria-hidden="true"></i></a>@endforeach
            @auth<a href="{{ route('dashboard') }}">{{ __('Open workspace') }} <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a>@else<a href="{{ route('login') }}">{{ __('Sign in') }} <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a>@endauth
        </nav>
        <x-language-switcher />
    </div>
</div>

<main id="public-main">
    <section class="public-hero" aria-labelledby="publicHeroTitle">
        <div id="homePropertySlider" class="carousel slide carousel-fade public-hero-slider" data-property-slider aria-label="{{ __('Featured active properties') }}">
            <div class="carousel-inner">
                @foreach($heroSlides as $slide)
                    <div class="carousel-item {{ $loop->first ? 'active' : '' }}" data-property-name="{{ $slide['name'] }}" data-property-meta="{{ $slide['meta'] }}">
                        <img class="public-hero-media" src="{{ $slide['image'] }}" alt="{{ $slide['name'] }}" width="1920" height="1047" @if($loop->first) fetchpriority="high" @else loading="lazy" @endif>
                    </div>
                @endforeach
            </div>
            @if($heroSlides->count() > 1)
                <div class="public-slider-controls">
                    <button type="button" data-bs-target="#homePropertySlider" data-bs-slide="prev" aria-label="{{ __('Previous property') }}"><i class="bi bi-arrow-left" aria-hidden="true"></i></button>
                    <span><strong id="sliderPosition">1</strong> / {{ $heroSlides->count() }}</span>
                    <button type="button" data-bs-target="#homePropertySlider" data-bs-slide="next" aria-label="{{ __('Next property') }}"><i class="bi bi-arrow-right" aria-hidden="true"></i></button>
                </div>
                <div class="carousel-indicators public-slider-indicators">
                    @foreach($heroSlides as $slide)<button type="button" data-bs-target="#homePropertySlider" data-bs-slide-to="{{ $loop->index }}" class="{{ $loop->first ? 'active' : '' }}" @if($loop->first) aria-current="true" @endif aria-label="{{ __('Show :property', ['property' => $slide['name']]) }}"></button>@endforeach
                </div>
            @endif
        </div>
        <div class="public-hero-shade"></div>
        <div class="public-hero-content">
            <span class="public-kicker">{{ __('Homes, communities, and care in one place') }}</span>
            <h1 id="publicHeroTitle">{{ $banner?->localized('title') ?? __('A better way to feel at home.') }}</h1>
            <div class="public-hero-body rich-text-content">{!! \App\Support\RichText::render($banner?->localized('body') ?? __('Discover available homes and stay connected to the people who manage them.')) !!}</div>
            <a class="public-primary-action" href="#properties">{{ __('Explore available homes') }} <i class="bi bi-arrow-down" aria-hidden="true"></i></a>
            @if($usingPropertySlider)<div class="public-slider-caption" aria-live="polite"><strong id="sliderPropertyName">{{ $heroSlides->first()['name'] }}</strong><span id="sliderPropertyMeta">{{ $heroSlides->first()['meta'] }}</span></div>@endif
        </div>
        <div class="public-hero-stats" aria-label="{{ __('Public website summary') }}">
            <div><strong>{{ $propertyCount }}</strong><span>{{ __('Listed properties') }}</span></div>
            <div><strong>{{ $organizationCount }}</strong><span>{{ __('Participating managers') }}</span></div>
        </div>
        <a class="public-scroll-cue" href="#properties" aria-label="{{ __('Scroll to available properties') }}"><span>{{ __('Discover') }}</span><i class="bi bi-arrow-down" aria-hidden="true"></i></a>
    </section>

    <section class="public-listings" id="properties" aria-labelledby="propertiesTitle">
        <div class="public-section-heading">
            <div><span class="public-kicker">{{ __('The current collection') }}</span><h2 id="propertiesTitle">{{ __('Places to live.') }}<br>{{ __('People who listen.') }}</h2></div>
            <p>{{ __('Search public homes, compare amenities, and check which units are available for your exact move-in and lease-end dates.') }}</p>
        </div>

        <form class="public-search" method="GET" action="{{ route('home') }}#properties" aria-label="{{ __('Property availability search') }}">
            <input type="hidden" name="search" value="1">
            <div class="public-search-location"><label for="propertySearch">{{ __('Property or location') }}</label><div><i class="bi bi-search" aria-hidden="true"></i><input id="propertySearch" name="q" value="{{ old('q', $filters['q'] ?? '') }}" placeholder="{{ __('Name, city, region, ward or village') }}"></div></div>
            <div><label for="propertyType">{{ __('Property type') }}</label><select id="propertyType" name="type"><option value="">{{ __('Any type') }}</option>@foreach($propertyTypes as $type)<option value="{{ $type }}" @selected(($filters['type'] ?? '') === $type)>{{ $type }}</option>@endforeach</select></div>
            <div><label for="propertyBedrooms">{{ __('Minimum bedrooms') }}</label><select id="propertyBedrooms" name="bedrooms"><option value="">{{ __('Any number') }}</option>@for($bedrooms = 0; $bedrooms <= 5; $bedrooms++)<option value="{{ $bedrooms }}" @selected(isset($filters['bedrooms']) && (string) $filters['bedrooms'] === (string) $bedrooms)>{{ $bedrooms === 0 ? __('Studio') : $bedrooms.'+' }}</option>@endfor</select></div>
            <div><label for="searchStart">{{ __('Move-in date') }}</label><input id="searchStart" type="date" name="start_date" value="{{ old('start_date', $startDate) }}" min="{{ today()->toDateString() }}" required></div>
            <div><label for="searchEnd">{{ __('Lease end date') }}</label><input id="searchEnd" type="date" name="end_date" value="{{ old('end_date', $endDate) }}" min="{{ today()->addDay()->toDateString() }}" required></div>
            <button class="public-search-submit" type="submit">{{ __('Check availability') }} <i class="bi bi-arrow-right" aria-hidden="true"></i></button>
        </form>
        @if($errors->any())<div class="alert alert-danger mt-3" role="alert"><strong>{{ __('Please check your search dates and filters.') }}</strong><ul class="mb-0 mt-1">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        @if($searching)<div class="public-search-summary"><span><i class="bi bi-calendar2-check" aria-hidden="true"></i> {{ __('Showing homes with at least one available unit from :start to :end.', ['start' => \Carbon\Carbon::parse($startDate)->format('M j, Y'), 'end' => \Carbon\Carbon::parse($endDate)->format('M j, Y')]) }}</span><a href="{{ route('home') }}#properties">{{ __('Clear search') }}</a></div>@endif

        @if($properties->isNotEmpty())
            <svg class="public-mask-defs" aria-hidden="true" focusable="false"><defs><clipPath id="home-organic-mask" clipPathUnits="objectBoundingBox"><path d="M0.035,0.08 C0.02,0.025 0.12,0.005 0.24,0.02 C0.42,-0.005 0.62,0.035 0.78,0.015 C0.92,0.005 0.985,0.09 0.975,0.23 C0.995,0.4 0.965,0.56 0.985,0.75 C0.99,0.9 0.91,0.985 0.76,0.975 C0.58,0.995 0.4,0.96 0.22,0.985 C0.09,0.99 0.015,0.91 0.025,0.76 C0.005,0.55 0.045,0.31 0.035,0.08 Z"></path></clipPath></defs></svg>
            <div class="public-property-grid">
                @foreach($properties as $property)
                    @php
                        $isSale = $property->listing_type === 'sale';
                        $amount = $isSale ? $property->sale_price : $property->rent_price;
                        $decimals = $amount !== null && (float) $amount !== floor((float) $amount) ? 2 : 0;
                        $price = $amount !== null ? \App\Support\Currency::format($amount, $property->organization, $decimals) : __('Ask for pricing');
                        $image = $property->thumbnail_path ? route('public.media', $property->thumbnail_path) : $fallbackImages[$loop->index % count($fallbackImages)];
                    @endphp
                    <article class="public-property public-property-{{ ($loop->index % 4) + 1 }}">
                        <div class="public-property-image"><img src="{{ $image }}" alt="{{ $property->name }} — {{ $property->type }}" loading="lazy" width="1200" height="900"><span>{{ $property->type }}</span></div>
                        <div class="public-property-copy"><div><span class="public-kicker">{{ collect([$property->city, $property->region])->filter()->join(', ') }}</span><h3>{{ $property->name }}</h3></div><div class="public-property-price"><strong>{{ $price }}</strong><span>{{ $isSale ? __('Sale price') : ($property->listing_type === 'both' ? __('Starting rent') : __('Per month')) }}</span></div></div>
                        <p>{{ Str::limit(strip_tags($property->description), 180) }}</p>
                        @if($property->amenities)<ul class="public-amenities" aria-label="{{ __('Amenities') }}">@foreach(array_slice($property->amenities, 0, 4) as $amenity)<li>{{ $amenity }}</li>@endforeach</ul>@endif
                        <div class="public-property-actions"><span class="public-manager">{{ __('Listed by :manager', ['manager' => $property->organization->brand_name]) }}</span><button class="public-view-button" type="button" data-bs-toggle="modal" data-bs-target="#propertyModal{{ $property->id }}">{{ __('View more') }} <i class="bi bi-arrow-up-right" aria-hidden="true"></i></button></div>
                        <span class="public-availability-note"><i class="bi bi-door-open" aria-hidden="true"></i> {{ trans_choice(':count unit available for these dates|:count units available for these dates', $property->available_units_count, ['count' => $property->available_units_count]) }}</span>
                    </article>
                @endforeach
            </div>

            @foreach($properties as $property)
                @php
                    $modalFallbackImage = $fallbackImages[$loop->index % count($fallbackImages)];
                    $modalGallery = collect([$property->thumbnail_path, ...($property->photos ?? [])])->filter()->unique()->map(fn ($path) => route('public.media', $path))->values();
                    if ($modalGallery->isEmpty()) $modalGallery->push($modalFallbackImage);
                @endphp
                <div class="modal fade public-detail-modal" id="propertyModal{{ $property->id }}" tabindex="-1" aria-labelledby="propertyModalTitle{{ $property->id }}" aria-hidden="true">
                    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
                        <div class="modal-header"><div><span class="public-kicker">{{ $property->type }} · {{ $property->city }}</span><h2 class="modal-title" id="propertyModalTitle{{ $property->id }}">{{ $property->name }}</h2></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button></div>
                        <div class="modal-body">
                            <div class="public-modal-gallery">@foreach($modalGallery as $image)<img src="{{ $image }}" alt="{{ $property->name }} {{ __('photo :number', ['number' => $loop->iteration]) }}" loading="lazy">@endforeach</div>
                            <div class="public-detail-layout">
                                <div><h3>{{ __('About this property') }}</h3><div class="public-detail-description rich-text-content">{!! \App\Support\RichText::render($property->description ?: __('Contact the property manager for more information about this home.')) !!}</div><dl class="public-detail-list"><div><dt>{{ __('Address') }}</dt><dd>{{ $property->address }}, {{ $property->city }}</dd></div><div><dt>{{ __('Area') }}</dt><dd>{{ collect([$property->village, $property->ward, $property->district, $property->region])->filter()->join(', ') ?: __('Contact the manager for location details') }}</dd></div>@if($property->nearby)<div><dt>{{ __('Nearby') }}</dt><dd>{{ $property->nearby }}</dd></div>@endif<div><dt>{{ __('Selected dates') }}</dt><dd>{{ \Carbon\Carbon::parse($startDate)->format('M j, Y') }} — {{ \Carbon\Carbon::parse($endDate)->format('M j, Y') }}</dd></div>@if($property->latitude !== null && $property->longitude !== null)<div><dt>{{ __('Coordinates') }}</dt><dd class="mono">{{ $property->latitude }}, {{ $property->longitude }}</dd></div>@endif</dl>@if($property->latitude !== null && $property->longitude !== null)<div class="public-map-actions"><button class="public-view-button" type="button" data-open-map data-property-name="{{ $property->name }}" data-latitude="{{ $property->latitude }}" data-longitude="{{ $property->longitude }}"><i class="bi bi-map" aria-hidden="true"></i> {{ __('View on map & calculate distance') }}</button><a class="public-text-action" href="https://www.openstreetmap.org/?mlat={{ $property->latitude }}&amp;mlon={{ $property->longitude }}#map=15/{{ $property->latitude }}/{{ $property->longitude }}" target="_blank" rel="noopener noreferrer">{{ __('Open in OpenStreetMap') }} <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i></a></div>@endif</div>
                                <div class="public-detail-features">@if($property->amenities)<h3>{{ __('Amenities') }}</h3><ul class="public-amenities">@foreach($property->amenities as $amenity)<li>{{ $amenity }}</li>@endforeach</ul>@endif @if($property->advantages)<h3>{{ __('Advantages') }}</h3><ul class="public-amenities">@foreach($property->advantages as $advantage)<li>{{ $advantage }}</li>@endforeach</ul>@endif</div>
                            </div>
                            <section class="public-unit-section" aria-labelledby="unitTitle{{ $property->id }}"><div class="public-unit-heading"><div><span class="public-kicker">{{ __('Live lease-date availability') }}</span><h3 id="unitTitle{{ $property->id }}">{{ __('Units and vacancy status') }}</h3></div><span>{{ __(':available of :total available', ['available' => $property->available_units_count, 'total' => $property->units->count()]) }}</span></div>
                                <div class="public-unit-list">@forelse($property->units as $unit)<article class="public-unit"><div class="public-unit-title"><div><span>{{ __('Unit') }}</span><h4>{{ $unit->unit_number }}</h4></div><span class="public-unit-status {{ $unit->available_for_dates ? 'available' : 'unavailable' }}">{{ $unit->available_for_dates ? __('Available') : ($unit->status === 'vacant' ? __('Unavailable for these dates') : __('Currently occupied')) }}</span></div><div class="public-unit-specs"><span><i class="bi bi-bed" aria-hidden="true"></i> {{ trans_choice(':count bedroom|:count bedrooms', $unit->bedrooms, ['count' => $unit->bedrooms]) }}</span><span><i class="bi bi-droplet" aria-hidden="true"></i> {{ trans_choice(':count bathroom|:count bathrooms', $unit->bathrooms, ['count' => $unit->bathrooms]) }}</span>@if($unit->floor)<span><i class="bi bi-building" aria-hidden="true"></i> {{ __('Floor :floor', ['floor' => $unit->floor]) }}</span>@endif</div><div class="public-unit-price"><strong>{{ \App\Support\Currency::format($unit->rent, $property->organization) }}</strong><span>{{ __('per :period', ['period' => $unit->rent_type === 'annually' ? __('year') : __('month')]) }} · {{ __('Deposit :amount', ['amount' => \App\Support\Currency::format($unit->deposit, $property->organization)]) }}</span></div>@if($unit->available_for_dates && $property->listing_type !== 'sale')<a class="public-apply-button" href="{{ route('public.applications.create', [$property, $unit, 'start_date' => $startDate, 'end_date' => $endDate]) }}">{{ __('Apply for this unit') }} <i class="bi bi-arrow-right" aria-hidden="true"></i></a>@endif @if(! $unit->available_for_dates || $property->listing_type === 'sale')<button class="public-apply-button" type="button" disabled>{{ __('Not available for application') }}</button>@endif</article>@empty<div class="public-empty"><p>{{ __('No units have been published for this property yet.') }}</p></div>@endforelse</div>
                            </section>
                        </div>
                        <div class="modal-footer"><span>{{ __('Managed by :manager', ['manager' => $property->organization->brand_name]) }}</span><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('Close') }}</button></div>
                    </div></div>
                </div>
            @endforeach
        @else
            <div class="public-empty"><i class="bi bi-buildings" aria-hidden="true"></i><h3>{{ $searching ? __('No homes match these dates and filters.') : __('New homes are being prepared.') }}</h3><p>{{ $searching ? __('Try another location, fewer bedrooms, or a different lease period.') : __('There are no public listings right now. Please check again soon or sign in to your existing workspace.') }}</p>@if($searching)<a class="public-view-button" href="{{ route('home') }}#properties">{{ __('View all properties') }}</a>@endif</div>
        @endif
    </section>

    <section class="public-experience" id="experience" aria-labelledby="experienceTitle">
        <div class="public-experience-image"><img src="{{ $experienceImage }}" alt="{{ $experience?->localized('title') ?? __('Resident-first management') }}" loading="lazy" width="1000" height="997"></div>
        <div class="public-experience-content"><span class="public-kicker">{{ __('One continuous relationship') }}</span><h2 id="experienceTitle">{{ $experience?->localized('title') ?? __('Resident-first management') }}</h2><div class="public-experience-lead rich-text-content">{!! \App\Support\RichText::render($experience?->localized('body') ?? __('Clear payments, documented maintenance, and straightforward communication.')) !!}</div><ol class="public-process"><li><span>01</span><div><h3>{{ __('Move in with clarity') }}</h3><p>{{ __('Review agreements, complete inspections, and keep important documents together.') }}</p></div></li><li><span>02</span><div><h3>{{ __('Ask without chasing') }}</h3><p>{{ __('Send repair requests with photos, follow progress, and receive account updates.') }}</p></div></li><li><span>03</span><div><h3>{{ __('Stay connected') }}</h3><p>{{ __('Manage rent, renewals, shared spaces, visitors, and community conversations.') }}</p></div></li></ol>@auth<a class="public-text-action" href="{{ route('dashboard') }}">{{ __('Continue to your workspace') }} <i class="bi bi-arrow-right" aria-hidden="true"></i></a>@else<a class="public-text-action" href="{{ route('login') }}">{{ __('Access your resident or manager account') }} <i class="bi bi-arrow-right" aria-hidden="true"></i></a>@endauth</div>
    </section>

    @foreach($sections->skip(1) as $section)
        <section class="public-experience public-experience-extra {{ $section->image_path ? '' : 'public-experience-without-image' }} {{ $loop->even ? 'public-experience-reverse' : '' }}" id="section-{{ $section->id }}" aria-labelledby="sectionTitle{{ $section->id }}">
            @if($section->image_path)<div class="public-experience-image"><img src="{{ route('public.media', $section->image_path) }}" alt="{{ $section->localized('title') }}" loading="lazy" width="1000" height="997"></div>@endif
            <div class="public-experience-content"><span class="public-kicker">{{ $brandName }}</span><h2 id="sectionTitle{{ $section->id }}">{{ $section->localized('title') }}</h2><div class="public-experience-lead rich-text-content">{!! \App\Support\RichText::render($section->localized('body')) !!}</div></div>
        </section>
    @endforeach

    <section class="public-journal" id="journal" aria-labelledby="journalTitle">
        <div class="public-section-heading"><div><span class="public-kicker">{{ $journalHeading?->localized('body') ?? __('Notes for better living') }}</span><h2 id="journalTitle">{{ $journalHeading?->localized('title') ?? __('From the journal.') }}</h2></div><p>{{ __('Practical guidance published by participating property teams. Open any article to read the full story.') }}</p></div>
        @if($posts->isNotEmpty())<div class="public-post-list">@foreach($posts as $post)<article><span class="public-post-date">{{ $post->published_at->locale(app()->getLocale())->isoFormat('MMM D, YYYY') }}</span>@if($post->image_path)<img class="public-post-image" src="{{ route('public.media', $post->image_path) }}" alt="{{ $post->localized('title') }}" loading="lazy">@endif<div><span class="public-kicker">{{ $post->organization->brand_name }}</span><h3>{{ $post->localized('title') }}</h3><p>{{ $post->localized('excerpt') }}</p><button class="public-view-button" type="button" data-bs-toggle="modal" data-bs-target="#postModal{{ $post->id }}">{{ __('Read article') }} <i class="bi bi-arrow-right" aria-hidden="true"></i></button></div></article>@endforeach</div>@else<div class="public-journal-empty"><p>{{ __('Moving guides, resident stories, and property-care notes will appear here when published.') }}</p></div>@endif
    </section>
</main>

@foreach($posts as $post)<div class="modal fade public-detail-modal" id="postModal{{ $post->id }}" tabindex="-1" aria-labelledby="postModalTitle{{ $post->id }}" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><article class="modal-content"><div class="modal-header"><div><span class="public-kicker">{{ $post->organization->brand_name }} · {{ $post->published_at->isoFormat('MMM D, YYYY') }}</span><h2 class="modal-title" id="postModalTitle{{ $post->id }}">{{ $post->localized('title') }}</h2></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button></div><div class="modal-body">@if($post->image_path)<img class="public-article-image" src="{{ route('public.media', $post->image_path) }}" alt="{{ $post->localized('title') }}">@endif<div class="public-article-body rich-text-content">{!! \App\Support\RichText::render($post->localized('body')) !!}</div></div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('Close') }}</button></div></article></div></div>@endforeach

<div class="modal fade" id="propertyMapModal" tabindex="-1" aria-labelledby="mapPropertyName" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
        <div class="modal-header"><div><span class="public-kicker">{{ __('Property location') }}</span><h2 class="modal-title" id="mapPropertyName">{{ __('View on map') }}</h2></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button></div>
        <div class="modal-body">
            <div id="propertyMap" class="property-map" role="region" aria-label="{{ __('Interactive property map') }}"></div>
            <div class="property-distance-panel">
                <div><span class="public-kicker">{{ __('Distance from this property') }}</span><h3>{{ __('Choose a desired location') }}</h3><p>{{ __('Search for a place, enter its coordinates, or use your current device location. Distance is calculated in a straight line.') }}</p></div>
                <form id="propertyDistanceForm" class="property-distance-form">
                    <div class="property-destination-search"><label for="mapDestination">{{ __('Destination place or address') }}</label><div><input id="mapDestination" type="text" placeholder="{{ __('City, landmark, or address') }}"><button class="btn btn-outline-primary" id="mapFindDestination" type="button">{{ __('Find') }}</button></div></div>
                    <div class="row g-2"><div class="col-sm-6"><label for="mapDestinationLatitude">{{ __('Destination latitude') }}</label><input class="form-control" id="mapDestinationLatitude" type="number" min="-90" max="90" step="any" inputmode="decimal"></div><div class="col-sm-6"><label for="mapDestinationLongitude">{{ __('Destination longitude') }}</label><input class="form-control" id="mapDestinationLongitude" type="number" min="-180" max="180" step="any" inputmode="decimal"></div></div>
                    <div class="action-row"><button class="btn btn-outline-secondary" id="mapUseLocation" type="button"><i class="bi bi-crosshair" aria-hidden="true"></i> {{ __('Use my current location') }}</button><button class="btn btn-primary" type="submit">{{ __('Calculate distance') }}</button></div>
                </form>
                <output class="property-distance-result" id="mapDistance" aria-live="polite"></output>
                <div class="action-row"><a class="btn btn-outline-primary d-none" id="mapDirections" href="https://www.openstreetmap.org/directions" target="_blank" rel="noopener noreferrer">{{ __('Open directions') }} <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i></a><a class="public-text-action" id="mapOpenStreetMap" href="https://www.openstreetmap.org" target="_blank" rel="noopener noreferrer">{{ __('Open in OpenStreetMap') }} <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i></a></div>
            </div>
        </div>
        <div class="modal-footer"><small>{{ __('Map data © OpenStreetMap contributors. Distances are estimates, not travel routes.') }}</small><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('Close') }}</button></div>
    </div></div>
</div>

<footer class="public-footer">
    <a class="public-brand" href="{{ route('home') }}"><img src="{{ $brandLogo }}" alt="{{ $brandName }}" width="42" height="42"><span><strong>{{ $brandName }}</strong><small>{{ $brandTagline }}</small></span></a>
    <div class="public-footer-text rich-text-content">{!! \App\Support\RichText::render($footerText) !!}</div>
    <nav aria-label="{{ __('Footer navigation') }}">@foreach($footerLinks as $link)<a href="{{ $link['url'] }}">{{ __($link['label']) }}</a>@endforeach @foreach($publicPages as $publicPage)<a href="{{ route('public.pages.show', $publicPage) }}">{{ $publicPage->title }}</a>@endforeach @auth<a href="{{ route('dashboard') }}">{{ __('Workspace') }}</a>@else<a href="{{ route('login') }}">{{ __('Sign in') }}</a>@endauth</nav>
    <small>© {{ date('Y') }} {{ $footerCredit }}</small>
</footer>
</body>
</html>
