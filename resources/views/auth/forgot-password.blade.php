<x-layout :title="__('Reset your password')">
    <p>{{ __('Enter your email address and we will send you a link to choose a new password.') }}</p>

    <form method="POST" action="{{ route('password.email') }}" class="stack">
        @csrf

        <label for="email">{{ __('Email') }}</label>
        <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" required autofocus @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
        <x-field-error name="email" />

        <button type="submit">{{ __('Send reset link') }}</button>
    </form>
</x-layout>
