@props(['name' => 'language', 'languages', 'selected' => null])

<select id="{{ $name }}" name="{{ $name }}" required @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror>
    @foreach ($languages as $language)
        <option value="{{ $language->value }}" @selected(old($name, $selected) === $language->value)>
            {{ $language->nativeName() }}
        </option>
    @endforeach
</select>
