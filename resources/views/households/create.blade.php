<x-layout :title="__('Create a household')">
    <p>{{ __('You will be its first Helper. You can invite family members next.') }}</p>

    <form method="POST" action="{{ route('households.store') }}" class="stack">
        @csrf

        <label for="name">{{ __('Household name') }}</label>
        <input id="name" name="name" type="text" value="{{ old('name') }}" maxlength="100" required autofocus @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
        <x-field-error name="name" />

        <label for="timezone">{{ __('Time zone') }}</label>
        <x-timezone-select :timezones="$timezones" hint />
        <p class="hint" id="timezone-hint">{{ __('Deadlines like "due December 22" are read as the end of that day in this time zone.') }}</p>
        <x-field-error name="timezone" />

        <button type="submit">{{ __('Create household') }}</button>
    </form>
</x-layout>
