@props(['name' => 'timezone', 'timezones', 'selected' => null])

<select id="{{ $name }}" name="{{ $name }}" required @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror>
    <option value="">{{ __('Choose a time zone') }}</option>
    @foreach ($timezones as $timezone)
        <option value="{{ $timezone }}" @selected(old($name, $selected) === $timezone)>{{ $timezone }}</option>
    @endforeach
</select>
