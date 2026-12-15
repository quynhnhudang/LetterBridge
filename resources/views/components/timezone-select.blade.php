@props(['name' => 'timezone', 'timezones', 'selected' => null])

<select id="{{ $name }}" name="{{ $name }}" required>
    <option value="">{{ __('Choose a time zone') }}</option>
    @foreach ($timezones as $timezone)
        <option value="{{ $timezone }}" @selected(old($name, $selected) === $timezone)>{{ $timezone }}</option>
    @endforeach
</select>
