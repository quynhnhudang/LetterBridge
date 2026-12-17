<x-layout :title="__('Upload a letter')">
    <p><a href="{{ route('households.show', $household) }}">← {{ $household->name }}</a></p>

    <p>{{ __('Take a photo of the letter or choose a PDF. It is encrypted as soon as it arrives.') }}</p>

    <form method="POST" action="{{ route('households.documents.store', $household) }}" enctype="multipart/form-data" class="stack">
        @csrf

        <label for="document">{{ __('Letter') }}</label>
        {{-- Listing exact types (not image/*) asks iPhones to send HEIC photos as JPEG. --}}
        <input id="document" name="document" type="file" accept="application/pdf,image/jpeg,image/png" required aria-describedby="document-hint{{ $errors->has('document') ? ' document-error' : '' }}" @error('document') aria-invalid="true" @enderror>
        <p class="hint" id="document-hint">{{ __('PDF, JPEG or PNG, up to 10 MB.') }}</p>
        <x-field-error name="document" />

        <button type="submit">{{ __('Upload') }}</button>
    </form>
</x-layout>
