{{--
    The Helper checks each proposal against the letter's text, corrects what
    is wrong, and confirms. Proposals that are guesses are flagged, and each
    one links to where it was found in the letter.
--}}
@php
    $labels = [
        'document_type' => __('Kind of letter'),
        'counterparty' => __('Who sent it'),
        'amount' => __('Amount to pay'),
        'due_date' => __('Due date'),
        'account_reference' => __('Account or reference number'),
        'action_required' => __('What needs to be done'),
    ];
    $typeLabels = [
        'bill' => __('Bill'),
        'insurance' => __('Insurance'),
        'school' => __('School'),
        'appointment' => __('Appointment'),
        'government' => __('Government'),
        'other' => __('Something else'),
    ];
    $marks = [];
    foreach ($fields as $name => $field) {
        if ($field->source !== null) {
            $marks[$field->source->page][] = ['start' => $field->source->start, 'end' => $field->source->end, 'id' => "source-{$name}", 'label' => $labels[$name]];
        }
    }
@endphp

<x-layout :title="__('Check this letter')">
    <p><a href="{{ route('households.documents.show', [$household, $document]) }}">{{ __('Back to the letter') }}</a></p>

    @if ($confirmedBefore)
        <p>{{ __('This letter was confirmed before and reopened. The boxes show what was confirmed last time; where that differs from what Letterbridge found, the finding is shown underneath. Correct anything that is wrong, then confirm.') }}</p>
    @else
        <p>{{ __('Letterbridge read this letter and found the details below. Check each one against the letter, correct anything that is wrong, then confirm. Nothing becomes a deadline until you do.') }}</p>
    @endif

    <div class="review">
        <form method="POST" action="{{ route('households.documents.confirm', [$household, $document]) }}" class="stack card">
            @csrf

            @foreach ($fields as $name => $field)
                <div class="review-field">
                    <label for="{{ $name }}">{{ $labels[$name] }}</label>

                    @if ($name === 'document_type')
                        <select id="document_type" name="document_type" @error('document_type') aria-invalid="true" aria-describedby="document_type-error" @enderror>
                            @foreach ($types as $type)
                                <option value="{{ $type->value }}" @selected(old('document_type', $field->value) === $type->value)>{{ $typeLabels[$type->value] }}</option>
                            @endforeach
                        </select>
                    @elseif ($name === 'action_required')
                        <textarea id="action_required" name="action_required" rows="3" @error('action_required') aria-invalid="true" aria-describedby="action_required-error" @enderror>{{ old('action_required', $field->value) }}</textarea>
                    @elseif ($name === 'due_date')
                        <input id="due_date" name="due_date" type="date" value="{{ old('due_date', $field->value) }}" @error('due_date') aria-invalid="true" aria-describedby="due_date-error" @enderror>
                    @elseif ($name === 'amount')
                        <input id="amount" name="amount" type="text" inputmode="decimal" value="{{ old('amount', $field->value) }}" @error('amount') aria-invalid="true" aria-describedby="amount-error" @enderror>
                    @elseif ($name === 'counterparty')
                        <input id="counterparty" name="counterparty" type="text" value="{{ old('counterparty', $field->value) }}" required @error('counterparty') aria-invalid="true" aria-describedby="counterparty-error" @enderror>
                    @else
                        <input id="account_reference" name="account_reference" type="text" value="{{ old('account_reference', $field->value) }}" @error('account_reference') aria-invalid="true" aria-describedby="account_reference-error" @enderror>
                    @endif

                    @if ($field->differsFromProposal())
                        <p class="hint">
                            {{ $field->proposed === null ? __('Letterbridge found nothing here.') : __('Letterbridge found: :value', ['value' => $name === 'document_type' ? $typeLabels[$field->proposed] ?? $field->proposed : $field->proposed]) }}
                            @if ($field->source !== null)
                                <a href="#source-{{ $name }}">{{ __('See where it was found (page :page)', ['page' => $field->source->page]) }}</a>
                            @endif
                        </p>
                    @elseif ($field->value === null)
                        <p class="hint">{{ __('Not found in the letter. Fill it in if the letter has it.') }}</p>
                    @else
                        <p class="hint">
                            @if (! $field->confirmedBefore && $field->confidence?->needsReview())
                                <strong>{{ __('Check carefully: this is a guess.') }}</strong>
                            @endif
                            @if ($field->source !== null)
                                <a href="#source-{{ $name }}">{{ __('See where it was found (page :page)', ['page' => $field->source->page]) }}</a>
                            @endif
                        </p>
                    @endif

                    {{-- One line per field, so FormErrorsTest can find every error this form shows. --}}
                    @switch($name)
                        @case('document_type') <x-field-error name="document_type" /> @break
                        @case('counterparty') <x-field-error name="counterparty" /> @break
                        @case('amount') <x-field-error name="amount" /> @break
                        @case('due_date') <x-field-error name="due_date" /> @break
                        @case('account_reference') <x-field-error name="account_reference" /> @break
                        @case('action_required') <x-field-error name="action_required" /> @break
                    @endswitch
                </div>
            @endforeach

            <button type="submit">{{ __('Confirm and save the deadline') }}</button>
        </form>

        <section aria-labelledby="letter-text">
            <h2 id="letter-text">{{ __('The letter\'s text') }}</h2>
            @foreach ($pages as $number => $text)
                @if (count($pages) > 1)
                    <h3>{{ __('Page :page', ['page' => $number]) }}</h3>
                @endif
                <pre class="letter-text">{{ App\Review\HighlightedText::render($text, $marks[$number] ?? []) }}</pre>
            @endforeach
        </section>
    </div>
</x-layout>
