{{--
    The household's confirmed deadlines. Due dates are shown in the
    household's time zone, the one the due day was confirmed in.
--}}
@php
    $tabLabels = ['open' => __('To do'), 'done' => __('Done'), 'dismissed' => __('Dismissed')];
    $typeLabels = [
        'bill' => __('Bill'),
        'insurance' => __('Insurance'),
        'school' => __('School'),
        'appointment' => __('Appointment'),
        'government' => __('Government'),
        'other' => __('Something else'),
    ];
@endphp

<x-layout :title="__('Deadlines')">
    <p><a href="{{ route('households.show', $household) }}">{{ __('Back to :household', ['household' => $household->name]) }}</a></p>

    <nav aria-label="{{ __('Show deadlines that are') }}">
        <ul class="tabs">
            @foreach ($statuses as $tab)
                <li>
                    <a href="{{ route('households.obligations.index', [$household, 'status' => $tab->value]) }}" @if ($tab === $status) aria-current="page" @endif>{{ $tabLabels[$tab->value] }}</a>
                </li>
            @endforeach
        </ul>
    </nav>

    @if ($obligations->isEmpty())
        <p class="muted">{{ $status === Letterbridge\Domain\Obligation\ObligationStatus::Open ? __('Nothing to do right now.') : __('Nothing here yet.') }}</p>
    @else
        <ul class="deadlines">
            @foreach ($obligations as $obligation)
                <li class="card">
                    <h2 class="deadline-title">
                        <a href="{{ route('households.documents.show', [$household, $obligation->document_id]) }}">{{ $obligation->counterparty?->name ?? __('Unknown sender') }}</a>
                    </h2>
                    <dl class="facts">
                        <dt>{{ __('Kind') }}</dt>
                        <dd>{{ $typeLabels[$obligation->document_type->value] }}</dd>
                        <dt>{{ __('Due') }}</dt>
                        <dd>{{ $obligation->due_at?->timezone($household->timezone)->toFormattedDateString() ?? __('No due date') }}</dd>
                        @if ($obligation->amount_cents !== null)
                            <dt>{{ __('Amount') }}</dt>
                            <dd>{{ Letterbridge\Domain\Extraction\Money::fromCents($obligation->amount_cents)->format() }}</dd>
                        @endif
                        @if ($obligation->account_last4 !== null)
                            <dt>{{ __('Account ending') }}</dt>
                            <dd>{{ $obligation->account_last4 }}</dd>
                        @endif
                    </dl>

                    @if ($obligation->status === Letterbridge\Domain\Obligation\ObligationStatus::Open)
                        <div class="row-actions">
                            @can('markDone', $obligation)
                                <form method="POST" action="{{ route('households.obligations.done', [$household, $obligation]) }}">
                                    @csrf
                                    <button type="submit">{{ __('Mark done') }}<span class="visually-hidden">: {{ $obligation->counterparty?->name }}</span></button>
                                </form>
                            @endcan
                            @can('dismiss', $obligation)
                                <form method="POST" action="{{ route('households.obligations.dismiss', [$household, $obligation]) }}">
                                    @csrf
                                    <button type="submit" class="secondary">{{ __('Dismiss') }}<span class="visually-hidden">: {{ $obligation->counterparty?->name }}</span></button>
                                </form>
                            @endcan
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</x-layout>
