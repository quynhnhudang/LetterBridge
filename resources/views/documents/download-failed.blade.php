{{-- The title stays generic: file names can be sensitive, and titles end up in browser history. --}}
<x-layout :title="__('This letter could not be opened')">
    <p>{{ __('Letterbridge could not unlock the stored copy of this letter, so it cannot be downloaded right now. Nothing was changed.') }}</p>
    <p>{{ __('Try again later. If it keeps happening, tell the person who set up Letterbridge for your household, so they can check the server.') }}</p>
    <p><a href="{{ route('households.documents.show', [$household, $document]) }}">{{ __('Back to the letter') }}</a></p>
</x-layout>
