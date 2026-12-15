@props(['status'])

{{-- A short status label for lists. The document page has the full message. --}}
@switch($status)
    @case(Letterbridge\Domain\Document\DocumentStatus::Uploaded)
    @case(Letterbridge\Domain\Document\DocumentStatus::Reading)
    @case(Letterbridge\Domain\Document\DocumentStatus::Extracting)
        {{ __('Being read') }}
        @break
    @case(Letterbridge\Domain\Document\DocumentStatus::NeedsReview)
        {{ __('Ready for review') }}
        @break
    @case(Letterbridge\Domain\Document\DocumentStatus::Confirmed)
        {{ __('Confirmed') }}
        @break
    @case(Letterbridge\Domain\Document\DocumentStatus::Failed)
        {{ __('Couldn\'t be read') }}
        @break
@endswitch
