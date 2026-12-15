{{--
    The part of the document page that changes while the letter is read.
    While the software is still working, it asks for an update every 2
    seconds, sending the status it shows so an unchanged status costs nothing.
--}}
@php($processing = $document->status->isBeingProcessed())
<div id="document-status"
    @if ($processing)
        hx-get="{{ route('households.documents.status', [$household, $document, 'shown' => $document->status->value]) }}"
        hx-trigger="every 2s"
        hx-swap="outerHTML"
    @endif
>
    <p class="status status-{{ $document->status->value }}">
        @switch($document->status)
            @case(Letterbridge\Domain\Document\DocumentStatus::Uploaded)
                {{ __('Waiting to be read…') }}
                @break
            @case(Letterbridge\Domain\Document\DocumentStatus::Reading)
                {{ __('Reading your letter…') }}
                @break
            @case(Letterbridge\Domain\Document\DocumentStatus::Extracting)
                {{ __('Looking for dates and amounts…') }}
                @break
            @case(Letterbridge\Domain\Document\DocumentStatus::NeedsReview)
                {{ trans_choice('Ready for review. We read 1 page.|Ready for review. We read :count pages.', $document->page_count ?? 1) }}
                @break
            @case(Letterbridge\Domain\Document\DocumentStatus::Confirmed)
                {{ __('Checked and confirmed.') }}
                @if ($document->obligation)
                    {{ $document->obligation->counterparty?->name }}
                    @if ($document->obligation->amount_cents !== null)
                        · {{ Letterbridge\Domain\Extraction\Money::fromCents($document->obligation->amount_cents)->format() }}
                    @endif
                    @if ($document->obligation->due_at)
                        · {{ __('due :date', ['date' => $document->obligation->due_at->timezone($household->timezone)->toFormattedDateString()]) }}
                    @endif
                @endif
                @break
            @case(Letterbridge\Domain\Document\DocumentStatus::Failed)
                @switch($document->failure_reason)
                    @case(Letterbridge\Domain\Document\ReadFailure::Unreadable)
                        {{ __('We couldn\'t read this letter. Try a new photo: flat, well lit, and with the whole page in view.') }}
                        @break
                    @case(Letterbridge\Domain\Document\ReadFailure::TooManyPages)
                        {{ __('This file has more than :max pages, so it wasn\'t read. Upload only the pages of the letter.', ['max' => config('letterbridge.reading.max_pages')]) }}
                        @break
                    @default
                        {{ __('Something went wrong on our side while reading this letter.') }}
                @endswitch
                @break
        @endswitch
    </p>

    @if ($document->status === Letterbridge\Domain\Document\DocumentStatus::NeedsReview)
        @can('review', $document)
            <p><a href="{{ route('households.documents.review', [$household, $document]) }}">{{ __('Check what was found') }}</a></p>
        @else
            <p>{{ __('A Helper in your household will check what was found.') }}</p>
        @endcan
    @endif

    @if ($document->status === Letterbridge\Domain\Document\DocumentStatus::Confirmed)
        @can('reopen', $document)
            <p><a href="{{ route('households.documents.reopen', [$household, $document]) }}">{{ __('Something wrong? Reopen for review') }}</a></p>
        @endcan
    @endif

    @if ($document->status->canRetry($document->failure_reason))
        @can('retry', $document)
            <form method="POST" action="{{ route('households.documents.retry', [$household, $document]) }}">
                @csrf
                <button type="submit">{{ __('Try again') }}</button>
            </form>
        @else
            <p>{{ __('A Helper in your household can try reading it again.') }}</p>
        @endcan
    @endif

    @if ($processing)
        <noscript><p><a href="{{ route('households.documents.show', [$household, $document]) }}">{{ __('Refresh to see the latest status') }}</a></p></noscript>
    @endif
</div>
