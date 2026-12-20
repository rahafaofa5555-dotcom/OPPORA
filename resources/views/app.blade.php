<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="student">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @if ($recaptchaKey = \App\Support\Recaptcha::siteKey())
    <meta name="recaptcha-site-key" content="{{ $recaptchaKey }}">
    @endif
    @if (\App\Http\Controllers\GoogleAuthController::enabled())
    <meta name="google-sign-in" content="enabled">
    @endif
    <title>{{ config('app.name', 'OPPORA') }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700" rel="stylesheet">
    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/js/app.jsx'])
</head>
<body>
    <div id="app"></div>
</body>
</html>
