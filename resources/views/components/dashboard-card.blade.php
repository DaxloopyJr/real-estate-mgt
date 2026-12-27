@props(['label', 'value', 'note' => '', 'icon' => 'bi-grid'])
<div class="dashboard-card">
    <div class="dashboard-card-top"><span>{{ __($label) }}</span><i class="bi {{ $icon }}" aria-hidden="true"></i></div>
    <strong>{{ $value }}</strong>
    @if($note !== '')<small>{{ $note }}</small>@endif
</div>
