<x-mail::message>
<x-mail-translation-note />
# {{ $heading }}

{{ __('A deadline from one of your household\'s letters is due on :date.', ['date' => $dueDate]) }}

{{ __('Kind of letter: :type', ['type' => $type]) }}

<x-mail::button :url="$url">
{{ __('See your deadlines') }}
</x-mail::button>

{{ __('You get these reminders because you are in :household on Letterbridge. A Helper in your household can turn them off for you.', ['household' => $householdName]) }}
</x-mail::message>
