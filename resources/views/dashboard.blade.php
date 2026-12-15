<x-layout :title="__('Welcome')">
    <p>{{ __('You are not in a household yet.') }}</p>

    <p><a href="{{ route('households.create') }}">{{ __('Create a household') }}</a></p>

    <p class="muted">
        {{ __('If someone invited you, open the link in their email. It brings you back here to join.') }}
    </p>
</x-layout>
