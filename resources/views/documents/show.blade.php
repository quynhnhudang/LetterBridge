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
            {{ $document->created_at->timezone($household->timezone)->isoFormat('LL') }}
            @if ($document->uploader)
                <span class="muted">· {{ $document->uploader->name }}</span>
            @endif
        </dd>
    </dl>

    @if ($summary)
        {{-- In the reader's own language, which may differ from the page's. --}}
        <section class="card" lang="{{ $summary->language->value }}" aria-labelledby="summary-heading">
            <h2 id="summary-heading">{{ __('In short', [], $summary->language->value) }}</h2>
            @if ($summary->language->value !== $pageLanguage && App\Translation\TranslationReview::hasUnreviewed($summary->language->value))
                <p class="translation-note" role="note">{{ __('Machine translation, not yet reviewed.', [], $summary->language->value) }}</p>
            @endif
            <p>{{ implode(' ', $summary->sentences) }}</p>
        </section>
    @endif

    <h2>{{ __('Status') }}</h2>
    {{-- This element stays on the page while its contents are swapped, so
         screen readers announce each change of status. --}}
    <div aria-live="polite" aria-atomic="true">
        @include('documents.status')
    </div>
</x-layout>
