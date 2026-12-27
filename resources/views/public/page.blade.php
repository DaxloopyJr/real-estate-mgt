@php
    $brandName = \App\Support\Brand::name($website);
    $websiteSettings = $website?->settings ?? [];
    $brandTagline = (app()->getLocale() === 'sw' ? ($websiteSettings['brand_tagline_sw'] ?? null) : null)
        ?: ($websiteSettings['brand_tagline'] ?? __('Property, together.'));
    $brandLogo = $website?->logo_path ? route('public.media', $website->logo_path) : '/icon-192.png';
    $footerText = (app()->getLocale() === 'sw' ? ($websiteSettings['footer_text_sw'] ?? null) : null)
        ?: ($websiteSettings['footer_text'] ?? __('Homes and property operations, connected with care.'));
    $footerCredit = (app()->getLocale() === 'sw' ? ($websiteSettings['footer_credit_sw'] ?? null) : null)
        ?: ($websiteSettings['footer_credit'] ?? $brandName);
    $otherPages = $publicPages->where('id', '!=', $page->id)->values();
@endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#54453F">
    <meta name="description" content="{{ Str::limit(\App\Support\RichText::plain($page->content), 160) }}">
    <title>{{ $page->title }} · {{ $brandName }}</title>
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="icon" href="/favicon.png" type="image/png">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <x-javascript-translations :organization="$website" />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="public-site">
<a class="skip-link" href="#public-main">{{ __('Skip to content') }}</a>
<header class="public-header">
    <a class="public-brand" href="{{ route('home') }}" aria-label="{{ $brandName }} {{ __('home') }}"><img src="{{ $brandLogo }}" alt="{{ $brandName }}" width="40" height="40"><span><strong>{{ $brandName }}</strong><small>{{ $brandTagline }}</small></span></a>
    <nav class="public-desktop-nav" aria-label="{{ __('Website navigation') }}">
        <a href="{{ route('home') }}">{{ __('Home') }}</a>
        <a href="{{ route('home') }}#properties">{{ __('Properties') }}</a>
        <a href="{{ route('home') }}#journal">{{ __('Journal') }}</a>
        @foreach($otherPages->take(2) as $publicPage)<a href="{{ route('public.pages.show', $publicPage) }}">{{ $publicPage->title }}</a>@endforeach
    </nav>
    <div class="public-header-actions">
        <x-language-switcher compact />
        @auth<a class="public-signin" href="{{ route('dashboard') }}">{{ __('Open workspace') }} <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a>@else<a class="public-signin" href="{{ route('login') }}">{{ __('Sign in') }} <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a>@endauth
        <button class="public-menu-button" type="button" data-bs-toggle="offcanvas" data-bs-target="#publicMenu" aria-controls="publicMenu" aria-label="{{ __('Open website navigation') }}"><i class="bi bi-list" aria-hidden="true"></i></button>
    </div>
</header>

<div class="offcanvas offcanvas-end public-drawer" tabindex="-1" id="publicMenu" aria-labelledby="publicMenuLabel">
    <div class="offcanvas-header"><strong id="publicMenuLabel">{{ __('Explore :brand', ['brand' => $brandName]) }}</strong><button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ __('Close') }}"></button></div>
    <div class="offcanvas-body"><nav aria-label="{{ __('Mobile website navigation') }}"><a href="{{ route('home') }}">{{ __('Home') }} <i class="bi bi-arrow-right" aria-hidden="true"></i></a><a href="{{ route('home') }}#properties">{{ __('Properties') }} <i class="bi bi-arrow-right" aria-hidden="true"></i></a><a href="{{ route('home') }}#journal">{{ __('Journal') }} <i class="bi bi-arrow-right" aria-hidden="true"></i></a>@foreach($publicPages as $publicPage)<a href="{{ route('public.pages.show', $publicPage) }}">{{ $publicPage->title }} <i class="bi bi-arrow-right" aria-hidden="true"></i></a>@endforeach</nav><x-language-switcher /></div>
</div>

<main class="public-page-main" id="public-main">
    <article class="public-page-article" aria-labelledby="publicPageTitle">
        <nav class="public-page-breadcrumb" aria-label="{{ __('Breadcrumb') }}"><a href="{{ route('home') }}">{{ __('Home') }}</a><span aria-hidden="true">/</span><span aria-current="page">{{ $page->title }}</span></nav>
        <header class="public-page-heading"><span class="public-kicker">{{ $brandName }}</span><h1 id="publicPageTitle">{{ $page->title }}</h1></header>
        <div class="public-page-content rich-text-content">{!! \App\Support\RichText::render($page->content) !!}</div>
        <a class="public-text-action" href="{{ route('home') }}#properties">{{ __('Explore available homes') }} <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
    </article>
</main>

<footer class="public-footer">
    <a class="public-brand" href="{{ route('home') }}"><img src="{{ $brandLogo }}" alt="{{ $brandName }}" width="42" height="42"><span><strong>{{ $brandName }}</strong><small>{{ $brandTagline }}</small></span></a>
    <div class="public-footer-text rich-text-content">{!! \App\Support\RichText::render($footerText) !!}</div>
    <nav aria-label="{{ __('Footer navigation') }}"><a href="{{ route('home') }}">{{ __('Home') }}</a><a href="{{ route('home') }}#properties">{{ __('Properties') }}</a>@foreach($publicPages as $publicPage)<a href="{{ route('public.pages.show', $publicPage) }}">{{ $publicPage->title }}</a>@endforeach @auth<a href="{{ route('dashboard') }}">{{ __('Workspace') }}</a>@else<a href="{{ route('login') }}">{{ __('Sign in') }}</a>@endauth</nav>
    <small>© {{ date('Y') }} {{ $footerCredit }}</small>
</footer>
</body>
</html>
