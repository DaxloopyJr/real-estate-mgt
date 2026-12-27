@props(['compact' => false])
<form method="POST" action="{{ route('locale.update') }}" class="language-switcher">
    @csrf
    <input type="hidden" name="locale" value="{{ app()->getLocale() === 'sw' ? 'en' : 'sw' }}">
    <button type="submit" class="{{ $compact ? 'language-button compact' : 'language-button' }}" aria-label="{{ app()->getLocale() === 'sw' ? 'Badilisha hadi Kiingereza' : __('Switch to Swahili') }}">
        <i class="bi bi-globe2" aria-hidden="true"></i>
        <span>{{ app()->getLocale() === 'sw' ? 'English' : 'Kiswahili' }}</span>
    </button>
</form>
