{{--
    Says what reopening will do before the Helper does it: the deadline is
    dismissed if it is still open, and the earlier review stays in the history.
--}}
@php($open = $obligation?->status === Letterbridge\Domain\Obligation\ObligationStatus::Open)
<x-layout :title="__('Reopen this letter')">
    <p><a href="{{ route('households.documents.show', [$household, $document]) }}">{{ __('Back to the letter') }}</a></p>

    <p>{{ __('Reopening sends this letter back to "needs review", so you can fix what was confirmed and confirm it again.') }}</p>

    <ul>
        @if ($open)
            <li>{{ __('Its current deadline will be dismissed, so no one is reminded about it. Confirming again creates a new deadline.') }}</li>
        @elseif ($obligation?->status === Letterbridge\Domain\Obligation\ObligationStatus::Done)
            <li>{{ __('Its deadline was marked done and stays done. Confirming again creates a new, open deadline.') }}</li>
        @else
            <li>{{ __('Confirming again creates a new deadline.') }}</li>
        @endif
        <li>{{ __('What was confirmed before stays in the letter\'s history.') }}</li>
    </ul>

    <form method="POST" action="{{ route('households.documents.reopen.store', [$household, $document]) }}">
        @csrf
        <button type="submit">{{ __('Reopen for review') }}</button>
    </form>
</x-layout>
