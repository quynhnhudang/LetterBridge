@props(['name' => 'role', 'roles', 'selected' => null])

<select id="{{ $name }}" name="{{ $name }}" required @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror>
    @foreach ($roles as $role)
        <option value="{{ $role->value }}" @selected(old($name, $selected) === $role->value)>{{ __($role->name) }}</option>
    @endforeach
</select>
