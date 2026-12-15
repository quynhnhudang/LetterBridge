<x-layout :title="$member->user->name">
    <p><a href="{{ route('households.show', $household) }}">← {{ $household->name }}</a></p>

    <form method="POST" action="{{ route('households.members.update', [$household, $member]) }}" class="stack">
        @csrf
        @method('PATCH')

        <label for="role">{{ __('Role') }}</label>
        <x-role-select :roles="$roles" :selected="$member->role->value" />
        <x-field-error name="role" />

        <label for="language">{{ __('Language for summaries and reminders') }}</label>
        <x-language-select :languages="$languages" :selected="$member->language->value" />
        <x-field-error name="language" />

        <label for="timezone">{{ __('Time zone') }}</label>
        <x-timezone-select :timezones="$timezones" :selected="$member->timezone" />
        <x-field-error name="timezone" />

        <input type="hidden" name="reminders_enabled" value="0">
        <label class="inline">
            <input type="checkbox" name="reminders_enabled" value="1" @checked(old('reminders_enabled', $member->reminders_enabled))>
            {{ __('Email reminders before each deadline') }}
        </label>

        <button type="submit">{{ __('Save') }}</button>
    </form>

    <h2>{{ __('Remove from household') }}</h2>
    <form method="POST" action="{{ route('households.members.destroy', [$household, $member]) }}">
        @csrf
        @method('DELETE')
        <x-field-error name="member" />
        <button type="submit" class="danger" @error('member') aria-describedby="member-error" @enderror>{{ __('Remove :name', ['name' => $member->user->name]) }}</button>
    </form>
</x-layout>
