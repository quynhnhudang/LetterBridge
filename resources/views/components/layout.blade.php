@props(['title'])

<!DOCTYPE html>
<html lang="{{ $pageLanguage ?? config('app.fallback_locale') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} · {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <header class="site-header">
        <a href="{{ url('/') }}" class="brand">{{ config('app.name') }}</a>

        @auth
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <span class="muted">{{ auth()->user()->name }}</span>
                <a href="{{ route('api-tokens.index') }}">{{ __('API tokens') }}</a>
                <button type="submit" class="link-button">{{ __('Log out') }}</button>
            </form>
        @endauth
    </header>

    <main class="page">
        @if ($unreviewedTranslation ?? false)
            <p class="translation-note" role="note">{{ __('Machine translation, not yet reviewed.') }}</p>
        @endif

        {{-- Fortify's email-verification page handles its own status code. --}}
        @if (session('status') && session('status') !== 'verification-link-sent')
            <p class="notice" role="status">{{ session('status') }}</p>
        @endif

        <h1>{{ $title }}</h1>

        {{ $slot }}
    </main>
</body>
</html>
