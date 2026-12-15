<x-layout :title="__('Choose a new password')">
    <form method="POST" action="{{ route('password.update') }}" class="stack">
        @csrf
        <input type="hidden" name="token" value="{{ $request->route('token') }}">

        <label for="email">{{ __('Email') }}</label>
        <input id="email" name="email" type="email" value="{{ old('email', $request->input('email')) }}" autocomplete="username" required @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
        <x-field-error name="email" />

        <label for="password">{{ __('New password') }}</label>
        <input id="password" name="password" type="password" autocomplete="new-password" required autofocus @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
        <x-field-error name="password" />

        <label for="password_confirmation">{{ __('New password again') }}</label>
        <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>

        <button type="submit">{{ __('Save new password') }}</button>
    </form>
</x-layout>
