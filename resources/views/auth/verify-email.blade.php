<x-layout :title="__('Check your email')">
    <p>{{ __('We sent a link to your email address. Open it to confirm the address belongs to you.') }}</p>

    @if (session('status') === 'verification-link-sent')
        <p class="notice" role="status">{{ __('A new link is on its way.') }}</p>
    @endif

    <form method="POST" action="{{ route('verification.send') }}">
        @csrf
        <button type="submit">{{ __('Send the link again') }}</button>
    </form>
</x-layout>
