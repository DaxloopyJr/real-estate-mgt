@php
    $user = auth()->user();
    $organization = $user?->organization;
    if ($user?->role === 'super_admin' && session('active_organization_id')) {
        $organization = \App\Models\Organization::find(session('active_organization_id'));
    }
    $applicationName = \App\Support\Brand::name($organization);
    $logoUrl = $organization?->logo_path ? route('public.media', $organization->logo_path) : '/icon-192.png';
    $brandSettings = $organization?->settings ?? [];
    $brandTagline = (app()->getLocale() === 'sw' ? ($brandSettings['brand_tagline_sw'] ?? null) : null)
        ?: ($brandSettings['brand_tagline'] ?? __('Property, together.'));
@endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="{{ $organization->primary_color ?? __('#0064E6')  }}">
    <title>@yield('title', 'Overview') · {{ $applicationName }}</title>
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="icon" href="/favicon.png" type="image/png">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <x-javascript-translations :organization="$organization" />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>:root{--brand:{{ $organization->primary_color ?? __('#0064E6')  }}}</style>
</head>
<body class="app-body">
@php
    $role = $user->role;
    $managerNav = [
        ['label' => 'Overview', 'icon' => 'bi-grid-1x2', 'items' => [
            ['Overview', 'dashboard', 'bi-grid-1x2', 'dashboard'],
        ]],
        ['label' => 'Property portfolio', 'icon' => 'bi-buildings', 'items' => [
            ['Properties', 'properties.index', 'bi-buildings', 'properties.*'],
            ['Units', 'units.index', 'bi-door-open', 'units.*'],
            ['Tenants', 'tenants.index', 'bi-person-vcard', 'tenants.*'],
        ]],
        ['label' => 'Leasing', 'icon' => 'bi-file-earmark-text', 'items' => [
            ['Leads & applications', 'applications.index', 'bi-person-lines-fill', 'applications.*,leads.*'],
            ['Agreements', 'agreements.index', 'bi-file-earmark-text', 'leases.*,agreements.*'],
            ['Lease offers', 'lease-offers.index', 'bi-file-earmark-plus', 'lease-offers.*'],
            ['Rent reviews', 'rent-reviews.index', 'bi-arrow-up-right-square', 'rent-reviews.*'],
        ]],
        ['label' => 'Finance', 'icon' => 'bi-cash-stack', 'items' => [
            ['Collections', 'collections.index', 'bi-cash-stack', 'collections.*'],
            [__('Invoices'), 'invoices.index', 'bi-receipt', 'invoices.*'],
            ['Utility billing', 'utilities.index', 'bi-lightning-charge', 'utilities.*'],
            ['Expenses', 'expenses.index', 'bi-wallet2', 'expenses.*'],
            ['Bank reconciliation', 'banking.index', 'bi-bank', 'banking.*'],
        ]],
        ['label' => 'Property operations', 'icon' => 'bi-tools', 'items' => [
            ['Maintenance', 'repairs.index', 'bi-tools', 'repairs.*'],
            ['Inspections', 'inspections.index', 'bi-clipboard2-check', 'inspections.*'],
            ['Maintainers', 'maintainers.index', 'bi-person-workspace', 'maintainers.*'],
            ['Calendar', 'calendar.index', 'bi-calendar3', 'calendar.*'],
        ]],
        ['label' => 'Resident engagement', 'icon' => 'bi-people', 'items' => [
            ['Messages', 'communication.messages', 'bi-chat-dots', 'communication.messages*'],
            ['Contact diary', 'communication.diary', 'bi-journal-text', 'communication.diary*'],
            ['Notices', 'notices.index', 'bi-megaphone', 'notices.*'],
            ['Support', 'support.index', 'bi-life-preserver', 'support.*'],
            ['Reviews', 'reviews.index', 'bi-star', 'reviews.*'],
            ['Community', 'community.index', 'bi-people', 'community.*'],
            ['Documents', 'documents.index', 'bi-folder2-open', 'documents.*'],
        ]],
        ['label' => 'Insights', 'icon' => 'bi-bar-chart', 'items' => [
            ['Reports', 'reports.index', 'bi-bar-chart', 'reports.*'],
        ]],
        ['label' => 'Administration', 'icon' => 'bi-sliders', 'items' => [
            ['Website content', 'admin.website', 'bi-window-desktop', 'admin.website,admin.pages.*,admin.posts.*,admin.content.*'],
            ['Users & roles', 'admin.users', 'bi-shield-lock', 'admin.users*,admin.roles.*'],
            ['Master data', 'admin.master-data', 'bi-list-check', 'admin.master-data*'],
            ['Activity log', 'admin.activity', 'bi-clock-history', 'admin.activity'],
            ['Settings', 'settings.index', 'bi-sliders', 'settings.*'],
        ]],
    ];
    if ($role === 'staff') {
        $routePermissions = [
            'properties.index' => 'properties', 'units.index' => 'units', 'tenants.index' => 'tenants',
            'applications.index' => 'leasing', 'agreements.index' => 'leasing', 'lease-offers.index' => 'leasing', 'rent-reviews.index' => 'leasing',
            'collections.index' => 'finance', 'invoices.index' => 'finance', 'utilities.index' => 'finance', 'expenses.index' => 'finance', 'banking.index' => 'finance',
            'repairs.index' => 'maintenance', 'inspections.index' => 'maintenance', 'maintainers.index' => 'maintenance', 'calendar.index' => 'maintenance',
            'communication.messages' => 'communication', 'communication.diary' => 'communication', 'notices.index' => 'communication', 'support.index' => 'communication',
            'reviews.index' => 'communication', 'community.index' => 'communication', 'documents.index' => 'communication', 'reports.index' => 'reports',
            'admin.website' => 'administration', 'admin.users' => 'administration', 'admin.master-data' => 'administration', 'admin.activity' => 'administration', 'settings.index' => 'administration',
        ];
        $managerNav = collect($managerNav)->map(function ($group) use ($routePermissions, $user) {
            $group['items'] = array_values(array_filter(
                $group['items'],
                fn ($item) => ! isset($routePermissions[$item[1]]) || $user->hasPermission($routePermissions[$item[1]])
            ));

            return $group;
        })->filter(fn ($group) => count($group['items']) > 0)->values()->all();
    }
    $nav = match($role) {
        'tenant' => [
            ['label' => 'Overview', 'icon' => 'bi-grid-1x2', 'items' => [
                ['Overview', 'dashboard', 'bi-grid-1x2', 'dashboard'],
            ]],
            ['label' => 'My home', 'icon' => 'bi-house-heart', 'items' => [
                ['My rental', 'invoices.index', 'bi-receipt', 'invoices.*'],
                ['Agreements', 'leases.index', 'bi-file-earmark-text', 'leases.*,agreements.*'],
                ['Inspections', 'inspections.index', 'bi-clipboard2-check', 'inspections.*'],
                ['Documents', 'documents.index', 'bi-folder2-open', 'documents.*'],
            ]],
            ['label' => 'Services', 'icon' => 'bi-tools', 'items' => [
                ['Maintenance', 'repairs.index', 'bi-tools', 'repairs.*'],
                ['Tenant assistant', 'assistant.index', 'bi-stars', 'assistant.*'],
            ]],
            ['label' => 'Resident community', 'icon' => 'bi-people', 'items' => [
                ['Notices', 'notices.index', 'bi-megaphone', 'notices.*'],
                ['Messages', 'communication.messages', 'bi-chat-dots', 'communication.messages*'],
                ['Support', 'support.index', 'bi-life-preserver', 'support.*'],
                ['Reviews', 'reviews.index', 'bi-star', 'reviews.*'],
                ['Community', 'community.index', 'bi-buildings', 'community.*'],
            ]],
        ],
        'maintainer' => [
            ['label' => 'Overview', 'icon' => 'bi-grid-1x2', 'items' => [
                ['Overview', 'dashboard', 'bi-grid-1x2', 'dashboard'],
            ]],
            ['label' => 'Field work', 'icon' => 'bi-tools', 'items' => [
                [__('Invoices'), 'invoices.index', 'bi-receipt', 'invoices.*'],
                [__('My jobs'), 'repairs.index', 'bi-tools', 'repairs.*'],
                ['Inspections', 'inspections.index', 'bi-clipboard2-check', 'inspections.*'],
            ]],
            ['label' => 'Communication', 'icon' => 'bi-chat-dots', 'items' => [
                ['Notices', 'notices.index', 'bi-megaphone', 'notices.*'],
                ['Messages', 'communication.messages', 'bi-chat-dots', 'communication.messages*'],
                ['Support', 'support.index', 'bi-life-preserver', 'support.*'],
                ['Documents', 'documents.index', 'bi-folder2-open', 'documents.*'],
            ]],
        ],
        'landlord' => [
            ['label' => 'Overview', 'icon' => 'bi-grid-1x2', 'items' => [
                ['Overview', 'dashboard', 'bi-grid-1x2', 'dashboard'],
            ]],
            ['label' => 'Portfolio', 'icon' => 'bi-buildings', 'items' => [
                ['My properties', 'properties.index', 'bi-buildings', 'properties.*'],
            ]],
            ['label' => 'Finance', 'icon' => 'bi-cash-stack', 'items' => [
                ['Collections', 'collections.index', 'bi-cash-stack', 'collections.*'],
                [__('Invoices'), 'invoices.index', 'bi-receipt', 'invoices.*'],
            ]],
            ['label' => 'Tenancy & care', 'icon' => 'bi-file-earmark-text', 'items' => [
                ['Leases', 'leases.index', 'bi-file-earmark-text', 'leases.*'],
                [__('Repairs'), 'repairs.index', 'bi-tools', 'repairs.*'],
            ]],
            ['label' => 'Communication', 'icon' => 'bi-chat-dots', 'items' => [
                ['Notices', 'notices.index', 'bi-megaphone', 'notices.*'],
                ['Support', 'support.index', 'bi-life-preserver', 'support.*'],
            ]],
        ],
        'super_admin' => session('active_organization_id') ? $managerNav : [
            ['label' => 'Platform', 'icon' => 'bi-grid-1x2', 'items' => [
                ['Platform overview', 'dashboard', 'bi-grid-1x2', 'dashboard'],
            ]],
        ],
        default => $managerNav,
    };
    $flatNav = collect($nav)->flatMap(fn ($group) => $group['items'])->values();
    $mobileNav = $flatNav->take(4)->all();
    $matchesRoute = fn (string $patterns): bool => request()->routeIs(...array_map('trim', explode(',', $patterns)));
    $currentGroup = collect($nav)->first(fn ($group) => collect($group['items'])->contains(fn ($item) => $matchesRoute($item[3])));
    $currentItem = $flatNav->first(fn ($item) => $matchesRoute($item[3]));
    $pageTitle = trim(html_entity_decode($__env->yieldContent('title', 'Overview'), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    $breadcrumbs = [['label' => 'Workspace', 'url' => route('dashboard'), 'current' => false]];
    if (request()->routeIs('dashboard')) {
        $breadcrumbs[] = ['label' => $currentItem[0] ?? 'Overview', 'url' => null, 'current' => true];
    } else {
        if ($currentGroup && $currentGroup['label'] !== ($currentItem[0] ?? null)) {
            $breadcrumbs[] = ['label' => $currentGroup['label'], 'url' => null, 'current' => false];
        }
        if ($currentItem) {
            $isIndex = request()->routeIs($currentItem[1]);
            $breadcrumbs[] = ['label' => $currentItem[0], 'url' => $isIndex ? null : route($currentItem[1]), 'current' => $isIndex];
            if (! $isIndex) $breadcrumbs[] = ['label' => $pageTitle, 'url' => null, 'current' => true];
        } else {
            $breadcrumbs[] = ['label' => $pageTitle, 'url' => null, 'current' => true];
        }
    }
    $unread = \App\Models\AppNotification::where('user_id', $user->id)->whereNull('read_at')->count();
@endphp
<a class="skip-link" href="#main-content">{{ __('Skip to content') }}</a>
<div class="page-progress" id="pageProgress" aria-hidden="true"><span></span></div>
<span class="visually-hidden" id="navigationStatus" aria-live="polite"></span>
<div class="app-shell">
    <aside class="app-sidebar d-none d-lg-flex" id="workspaceSidebar" aria-label="{{ __('Main navigation') }}">
        <a class="brand-lockup" href="{{ route('dashboard') }}" aria-label="{{ $applicationName }} home">
            <img src="{{ $logoUrl }}" alt="" width="38" height="38">
            <span><strong>{{ $applicationName }}</strong><small>{{ $brandTagline }}</small></span>
        </a>
        <div class="workspace-label">{{ __('Workspace') }} <span>{{ __(ucfirst(str_replace('_', ' ', $role))) }}</span></div>
        <nav class="sidebar-nav">
            <x-app-navigation :nav="$nav" context="desktop" />
        </nav>
        <div class="sidebar-foot">
            <button type="button" class="install-button" id="installApp" data-bs-toggle="modal" data-bs-target="#installModal"><i class="bi bi-phone" aria-hidden="true"></i> {{ __('Install mobile app') }}</button>
            <div class="connection-note"><span class="live-dot"></span> {{ __(':application API ready', ['application' => $applicationName]) }}</div>
        </div>
    </aside>

    <div class="app-stage">
        <header class="app-topbar">
            <div class="d-flex align-items-center gap-2 min-w-0">
                <button class="btn icon-button d-none d-lg-inline-flex" id="sidebarCollapse" type="button" aria-controls="workspaceSidebar" aria-expanded="true" aria-label="{{ __('Collapse navigation menu') }}" title="{{ __('Collapse navigation menu') }}"><i class="bi bi-layout-sidebar-inset" aria-hidden="true"></i></button>
                <button class="btn icon-button d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#mobileMenu" aria-label="{{ __('Open navigation') }}"><i class="bi bi-list"></i></button>
                <img src="{{ $logoUrl }}" class="d-lg-none mobile-brand" alt="" width="34" height="34">
                <div class="page-heading min-w-0">
                    <span class="topbar-context">{{ $organization->name ?? __('Platform administration') }}</span>
                    <h1>{{ __($pageTitle) }}</h1>
                </div>
            </div>
            <div class="topbar-actions">
                <x-language-switcher compact />
                <span class="network-status" id="networkStatus" data-online-label="{{ __('Online') }}" data-offline-label="{{ __('Offline') }}"><span class="live-dot"></span><span>{{ __('Online') }}</span></span>
                <a href="{{ route('notifications.index') }}" class="btn icon-button position-relative" aria-label="{{ __('Notifications, :count unread', ['count' => $unread]) }}">
                    <i class="bi bi-bell" aria-hidden="true"></i>
                    @if($unread)<span class="notification-count">{{ $unread }}</span>@endif
                </a>
                <div class="dropdown">
                    <button class="profile-button" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <span class="avatar">{{ collect(explode(' ', $user->name))->take(2)->map(fn($part) => strtoupper(substr($part, 0, 1)))->implode('') }}</span>
                        <span class="d-none d-md-block text-start"><strong>{{ $user->name }}</strong><small>{{ __(ucfirst(str_replace('_', ' ', $role))) }}</small></span>
                        <i class="bi bi-chevron-down d-none d-md-inline" aria-hidden="true"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end profile-menu">
                        <li><span class="dropdown-item-text"><strong>{{ $user->email }}</strong></span></li>
                        @if(in_array($role, ['owner', 'staff']))<li><a class="dropdown-item" href="{{ route('settings.index') }}"><i class="bi bi-sliders me-2"></i>{{ __('Workspace settings') }}</a></li>@endif
                        @if($role === 'super_admin' && session('active_organization_id'))<li><form method="POST" action="{{ route('admin.workspaces.exit') }}">@csrf<button class="dropdown-item" type="submit"><i class="bi bi-box-arrow-left me-2"></i>{{ __('Exit customer workspace') }}</button></form></li>@endif
                        <li><button class="dropdown-item" type="button" data-bs-toggle="modal" data-bs-target="#installModal"><i class="bi bi-phone me-2"></i>{{ __('Install app') }}</button></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><form method="POST" action="{{ route('logout') }}">@csrf<button class="dropdown-item" type="submit"><i class="bi bi-box-arrow-right me-2"></i>{{ __('Sign out') }}</button></form></li>
                    </ul>
                </div>
            </div>
        </header>

        <main class="app-main" id="main-content" tabindex="-1">
            <nav class="app-breadcrumbs" aria-label="{{ __('Breadcrumb') }}">
                <ol>
                    @foreach($breadcrumbs as $breadcrumb)
                        <li @if($breadcrumb['current']) aria-current="page" @endif>
                            @if($breadcrumb['url'] && ! $breadcrumb['current'])
                                <a href="{{ $breadcrumb['url'] }}">{{ __($breadcrumb['label']) }}</a>
                            @else
                                <span>{{ __($breadcrumb['label']) }}</span>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </nav>
            <div id="workspaceFeedback" data-success="{{ session('success') ?: session('status') }}" data-errors="{{ json_encode($errors->all(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) }}" hidden></div>
            @if($errors->any())
                <div class="alert alert-danger app-alert" role="alert"><strong>{{ __('Please check your entry.') }}</strong><ul class="mb-0 mt-1">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
            @endif
            @yield('content')
        </main>
    </div>
</div>

<nav class="mobile-bottom-nav d-lg-none" aria-label="{{ __('Mobile navigation') }}">
    @foreach($mobileNav as [$label, $routeName, $icon, $pattern])
        <a href="{{ route($routeName) }}" class="{{ $matchesRoute($pattern) ? 'active' : '' }}"><i class="bi {{ $icon }}" aria-hidden="true"></i><span>{{ __($label) }}</span></a>
    @endforeach
    <button type="button" data-bs-toggle="offcanvas" data-bs-target="#mobileMenu"><i class="bi bi-three-dots" aria-hidden="true"></i><span>{{ __('More') }}</span></button>
</nav>

<div class="offcanvas offcanvas-start mobile-menu" tabindex="-1" id="mobileMenu" aria-labelledby="mobileMenuLabel">
    <div class="offcanvas-header">
        <a class="brand-lockup" href="{{ route('dashboard') }}"><img src="{{ $logoUrl }}" alt="" width="38" height="38"><span><strong id="mobileMenuLabel">{{ $applicationName }}</strong><small>{{ $brandTagline }}</small></span></a>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ __('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <nav class="sidebar-nav">
            <x-app-navigation :nav="$nav" context="mobile" />
        </nav>
        <button type="button" class="install-button mt-3 w-100" data-bs-toggle="modal" data-bs-target="#installModal" data-bs-dismiss="offcanvas"><i class="bi bi-phone"></i> {{ __('Install mobile app') }}</button>
    </div>
</div>

<div class="modal fade" id="installModal" tabindex="-1" aria-labelledby="installTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content app-modal">
        <div class="modal-header"><div><span class="section-label">{{ $applicationName }} {{ __('PWA') }}</span><h2 class="modal-title fs-4" id="installTitle">{{ __('Take your workspace with you') }}</h2></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button></div>
        <div class="modal-body">
            <div class="install-hero"><img src="{{ $logoUrl }}" alt="{{ $applicationName }}" width="72" height="72"><p>{{ __('Install for quick access, push alerts, and an offline repair-request queue.') }}</p></div>
            <ol class="install-steps" id="installInstructions"><li>{{ __('Use your browser menu on this page.') }}</li><li>{{ __('Choose') }} <strong>{{ __('Install app') }}</strong> {{ __('or') }} <strong>{{ __('Add to Home Screen') }}</strong>.</li><li>{{ __('Launch :application from your home screen.', ['application' => $applicationName]) }}</li></ol>
            <button type="button" class="btn btn-primary w-100 d-none" id="nativeInstall">{{ __('Install now') }}</button>
        </div>
        <div class="modal-footer"><small>{{ __('On iPhone, open the Share menu to find Add to Home Screen.') }}</small></div>
    </div></div>
</div>
<div class="toast-container position-fixed bottom-0 end-0 p-3 app-toasts" aria-live="polite"></div>
<div id="workspace-modals">@yield('modals')</div>
<div id="workspace-scripts" hidden>@stack('scripts')</div>
</body>
</html>
