{{-- Shown once, straight after creating a token; never stored in the session. --}}
<x-layout :title="__('Your new token')">
    <p role="status">{{ __('Copy it now and keep it somewhere safe. It will not be shown again.') }}</p>

    <div class="stack">
        <label for="new-token">{{ __('Token: :name', ['name' => $token->name]) }}</label>
        <input id="new-token" type="text" value="{{ $plainTextToken }}" readonly autocomplete="off" spellcheck="false" aria-describedby="new-token-hint">
        <p class="hint" id="new-token-hint">{{ __('Stops working on :date.', ['date' => $token->expires_at?->isoFormat('LL')]) }}</p>
    </div>

    <p><a href="{{ route('api-tokens.index') }}">{{ __('Back to API tokens') }}</a></p>
</x-layout>
