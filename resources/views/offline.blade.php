<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0064E6">
    <title>{{ __('Offline') }} · {{ \App\Support\Brand::name() }}</title>
    <link rel="icon" href="/favicon.png">
    <style>
        *{box-sizing:border-box}body{margin:0;min-height:100dvh;display:grid;place-items:center;padding:24px;color:#152238;background:#f5f7fa;font:16px/1.6 -apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}.panel{width:100%;max-width:520px;padding:40px;background:#fff;border:1px solid #dce2ea;border-radius:12px}.logo{width:64px;height:64px;margin-bottom:28px;border-radius:14px}h1{margin:0 0 12px;font-size:30px;line-height:1.15}p{color:#5c687b}a,button{display:inline-flex;min-height:46px;align-items:center;justify-content:center;margin-top:12px;padding:10px 18px;color:#fff;background:#0064e6;border:0;border-radius:8px;font-weight:600;text-decoration:none;cursor:pointer}button:focus-visible,a:focus-visible{outline:3px solid #8dbdff;outline-offset:3px}
    </style>
</head>
<body>
    <main class="panel">
        <img class="logo" src="/icon-192.png" alt="{{ \App\Support\Brand::name() }}">
        <h1>{{ __('You’re offline') }}</h1>
        <p>{{ __('Your private account pages are not cached. Reconnect to see current balances and account details.') }}</p>
        <p>{{ __('If you submitted a repair while offline, it is safely queued on this device and will send when the app reconnects.') }}</p>
        <button type="button" onclick="location.reload()">{{ __('Try again') }}</button>
    </main>
</body>
</html>
