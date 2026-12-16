@props(['name' => 'timezone', 'timezones', 'selected' => null, 'hint' => false])

@php($describedBy = trim(($hint ? $name.'-hint ' : '').($errors->has($name) ? $name.'-error' : '')))

<select id="{{ $name }}" name="{{ $name }}" required @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif @error($name) aria-invalid="true" @enderror>
    <option value="">{{ __('Choose a time zone') }}</option>
    @foreach ($timezones as $timezone)
        <option value="{{ $timezone }}" @selected(old($name, $selected) === $timezone)>{{ $timezone }}</option>
    @endforeach
</select>
