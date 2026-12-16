@props(['name' => 'role', 'roles', 'selected' => null, 'hint' => false])

@php($describedBy = trim(($hint ? $name.'-hint ' : '').($errors->has($name) ? $name.'-error' : '')))

<select id="{{ $name }}" name="{{ $name }}" required @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif @error($name) aria-invalid="true" @enderror>
    @foreach ($roles as $role)
        <option value="{{ $role->value }}" @selected(old($name, $selected) === $role->value)>{{ __($role->name) }}</option>
    @endforeach
</select>
