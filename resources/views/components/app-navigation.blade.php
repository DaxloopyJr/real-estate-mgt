@props(['nav', 'context' => 'desktop'])

@foreach($nav as $index => $group)
    @php
        $matchesRoute = fn (string $patterns): bool => request()->routeIs(...array_map('trim', explode(',', $patterns)));
        $groupActive = collect($group['items'])->contains(fn ($item) => $matchesRoute($item[3]));
        $expanded = $groupActive || $index === 0;
        $groupId = $context.'-nav-group-'.$index;
    @endphp
    <section class="nav-module {{ $groupActive ? 'active' : '' }}" data-nav-module data-nav-group="{{ Str::slug($group['label']) }}" data-active="{{ $groupActive ? 'true' : 'false' }}">
        <button class="nav-module-toggle" type="button" data-nav-toggle aria-expanded="{{ $expanded ? 'true' : 'false' }}" aria-controls="{{ $groupId }}" title="{{ __($group['label']) }}">
            <i class="bi {{ $group['icon'] }}" aria-hidden="true"></i>
            <span>{{ __($group['label']) }}</span>
            <i class="bi bi-chevron-down nav-module-chevron" aria-hidden="true"></i>
        </button>
        <div class="nav-module-items" id="{{ $groupId }}" @if(! $expanded) hidden @endif>
            @foreach($group['items'] as [$label, $routeName, $icon, $pattern])
                <a href="{{ route($routeName) }}" class="sidebar-link {{ $matchesRoute($pattern) ? 'active' : '' }}" @if($matchesRoute($pattern)) aria-current="page" @endif>
                    <i class="bi {{ $icon }}" aria-hidden="true"></i>
                    <span>{{ __($label) }}</span>
                </a>
            @endforeach
        </div>
    </section>
@endforeach
