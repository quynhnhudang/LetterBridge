<x-layout :title="__('Log in')">
    <form method="POST" action="{{ route('login') }}" class="stack">
        @csrf

        <label for="email">{{ __('Email') }}</label>
        <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
        <x-field-error name="email" />

        <label for="password">{{ __('Password') }}</label>
        <input id="password" name="password" type="password" autocomplete="current-password" required @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
        <x-field-error name="password" />

        <label class="inline">
            <input type="checkbox" name="remember" value="1">
            {{ __('Keep me logged in') }}
        </label>

        <button type="submit">{{ __('Log in') }}</button>
    </form>

    <p>
        <a href="{{ route('password.request') }}">{{ __('Forgot your password?') }}</a>
        ·
        <a href="{{ route('register') }}">{{ __('Create an account') }}</a>
    </p>
</x-layout>
