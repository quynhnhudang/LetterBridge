<x-layout :title="__('Create an account')">
    <form method="POST" action="{{ route('register') }}" class="stack">
        @csrf

        <label for="name">{{ __('Name') }}</label>
        <input id="name" name="name" type="text" value="{{ old('name') }}" autocomplete="name" required autofocus @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
        <x-field-error name="name" />

        <label for="email">{{ __('Email') }}</label>
        <input id="email" name="email" type="email" value="{{ old('email', request('email')) }}" autocomplete="email" required @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
        <x-field-error name="email" />

        <label for="locale">{{ __('Language for Letterbridge') }}</label>
        <select id="locale" name="locale" required @error('locale') aria-invalid="true" aria-describedby="locale-error" @enderror>
            @foreach ($languages as $language)
                <option value="{{ $language->value }}" @selected(old('locale', 'en') === $language->value)>
                    {{ $language->nativeName() }}
                </option>
            @endforeach
        </select>
        <x-field-error name="locale" />

        <label for="password">{{ __('Password') }}</label>
        <input id="password" name="password" type="password" autocomplete="new-password" required aria-describedby="password-hint{{ $errors->has('password') ? ' password-error' : '' }}" @error('password') aria-invalid="true" @enderror>
        <p class="hint" id="password-hint">{{ __('At least 12 characters. A few words in a row works well.') }}</p>
        <x-field-error name="password" />

        <label for="password_confirmation">{{ __('Password again') }}</label>
        <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>

        <button type="submit">{{ __('Create account') }}</button>
    </form>

    <p><a href="{{ route('login') }}">{{ __('I already have an account') }}</a></p>
</x-layout>
