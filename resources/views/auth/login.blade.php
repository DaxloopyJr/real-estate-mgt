<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0064E6">
    <title>{{ __('Sign in') }} · {{ \App\Support\Brand::name() }}</title>
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="icon" href="/favicon.png">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <x-javascript-translations />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="login-body">
<main class="login-page">
    <section class="login-panel" aria-labelledby="loginTitle">
        <div class="login-language login-actions"><a class="login-home" href="{{ route('home') }}" aria-label="{{ __('Back to website home') }}" title="{{ __('Back to website home') }}"><i class="bi bi-house-door" aria-hidden="true"></i></a><x-language-switcher compact /></div>
        <div class="login-form-wrap">
            <a class="brand-lockup login-brand" href="{{ route('home') }}"><img src="/icon-192.png" alt="" width="44" height="44"><span><strong>{{ \App\Support\Brand::name() }}</strong><small>{{ __('Property, together.') }}</small></span></a>
            <span class="section-label">{{ __('Secure workspace') }}</span>
            <h1 id="loginTitle">{{ __('Welcome back.') }}</h1>
            <p class="lead">{{ __('Sign in to your home, jobs, or property business.') }}</p>
            @if($errors->any())<div class="alert alert-danger app-alert" role="alert">{{ $errors->first() }}</div>@endif
            @if(session('success'))<div class="alert alert-success app-alert" role="status">{{ session('success') }}</div>@endif
            <form method="POST" action="{{ route('login.store') }}">
                @csrf
                <div class="form-field"><label for="email" class="form-label">{{ __('Email address') }}</label><input id="email" name="email" type="email" class="form-control" value="{{ old('email') }}" autocomplete="email" required autofocus placeholder="you@example.com"></div>
                <div class="form-field"><div class="d-flex justify-content-between align-items-center gap-2"><label for="password" class="form-label">{{ __('Password') }}</label><a class="login-forgot" href="{{ route('password.request') }}">{{ __('Forgot password?') }}</a></div><input id="password" name="password" type="password" class="form-control" autocomplete="current-password" required placeholder="{{ __('Your password') }}"></div>
                <div class="form-check login-remember"><input class="form-check-input" type="checkbox" name="remember" id="remember"><label class="form-check-label" for="remember">{{ __('Keep me signed in') }}</label></div>
                <button class="btn btn-primary w-100" type="submit">{{ __('Sign in to :application', ['application' => \App\Support\Brand::name()]) }} <i class="bi bi-arrow-right ms-2" aria-hidden="true"></i></button>
            </form>
        </div>
    </section>
    <aside class="login-aside" aria-label="{{ __('Product overview') }}">
        <div class="login-aside-content"><span class="section-label text-white">{{ __('One connected property workspace') }}</span><h2>{{ __('Less chasing.') }}<br>{{ __('More caring.') }}</h2><p>{{ __('Rent collection, renewals, repairs, inspections and resident life—kept clear for everyone, from the first viewing to the final statement.') }}</p><div class="login-proof"><span>01 / {{ __('Collect rent') }}</span><span>02 / {{ __('Resolve repairs') }}</span><span>03 / {{ __('Grow carefully') }}</span></div></div>
    </aside>
</main>
</body>
</html>
