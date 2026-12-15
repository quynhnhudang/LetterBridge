{{-- The title stays generic: file names can be sensitive, and titles end up in browser history. --}}
<x-layout :title="__('Letter')">
    <p><a href="{{ route('households.show', $household) }}">{{ __('Back to :household', ['household' => $household->name]) }}</a></p>

    <dl class="facts">
        <dt>{{ __('File') }}</dt>
        <dd>
            <a href="{{ route('households.documents.download', [$household, $document]) }}">{{ $document->original_name }}</a>
            <span class="muted">· {{ Number::fileSize($document->size_bytes) }}</span>
        </dd>

        <dt>{{ __('Uploaded') }}</dt>
        <dd>
            {{ $document->created_at->timezone($household->timezone)->toFormattedDateString() }}
            @if ($document->uploader)
                <span class="muted">· {{ $document->uploader->name }}</span>
            @endif
        </dd>
    </dl>

    <h2>{{ __('Status') }}</h2>
    {{-- This element stays on the page while its contents are swapped, so
         screen readers announce each change of status. --}}
    <div aria-live="polite" aria-atomic="true">
        @include('documents.status')
    </div>
</x-layout>
