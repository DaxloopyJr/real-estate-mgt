@props(['organization' => null])
@php
    $javascriptKeys = [
        ':application is installed on this device.',
        'Online',
        'Offline',
        'Add the property name, type, and city first.',
        'Writing',
        'Draft added. Edit it to include your exact amenities and viewing details.',
        'The draft could not be created.',
        'Generate draft',
        'I could not answer just now. Please try again or contact your property manager.',
        'Send',
        'Account assistant',
        'Connected: :mode',
        'This browser does not support push notifications.',
        'Notification permission was not granted.',
        'Push notifications enabled',
        'Push notifications are enabled on this device.',
        'Push notifications could not be enabled.',
        'Offline storage is unavailable in this browser. Keep this page open and retry online.',
        'Saved to the offline queue. It will send automatically when you reconnect.',
        'Server validation needs attention',
        'An offline item still needs attention. Open the form to review it.',
        ':count offline item(s) synchronized.',
        'Close',
        'Select :level',
        'Select a :parent to load its :child options.',
        'Loading :level options…',
        'Location options could not be loaded.',
        ':count :level options loaded.',
        'No active :child options are available for this :parent.',
        'Location options could not be loaded. Check your connection and try again.',
        'Region',
        'District',
        'Ward',
        'Village',
        'Confirm action',
        'Continue',
        'Cancel',
        'Success',
        'Please check your entry.',
        'Loading page…',
        'Collapse navigation menu',
        'Expand navigation menu',
        'The page could not be loaded. Try again.',
        'The rich-text editor could not be loaded. Plain-text entry is still available.',
        'Use my current location',
        'Finding your location…',
        'Your browser could not determine your location. Enter coordinates instead.',
        'Destination not found. Try a more specific place or enter coordinates.',
        'Enter a destination or use your current location.',
        'Straight-line distance',
        'Open directions',
        'Location search is unavailable. Enter latitude and longitude instead.',
        'Current location coordinates added.',
        'Destination coordinates added.',
        'My current location',
        'Property location',
        'The interactive map could not be loaded. Use OpenStreetMap instead.',
    ];
    $javascriptTranslations = collect($javascriptKeys)
        ->mapWithKeys(fn (string $key) => [$key => __($key)])
        ->all();
@endphp
<script>
    window.SmartTenantTranslations = @json($javascriptTranslations);
    window.AppSettings = @json(['name' => \App\Support\Brand::name($organization)]);
    window.AppFeedback = @json([
        'success' => session('success') ?: session('status'),
        'errors' => $errors->all(),
    ]);
</script>
