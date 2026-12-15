@props(['name' => 'language', 'languages', 'selected' => null])

<select id="{{ $name }}" name="{{ $name }}" required>
    @foreach ($languages as $language)
        <option value="{{ $language->value }}" @selected(old($name, $selected) === $language->value)>
            {{ $language->nativeName() }}
        </option>
    @endforeach
</select>
