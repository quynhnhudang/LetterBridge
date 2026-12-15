<x-mail::message>
<x-mail-translation-note />
# {{ __('You are invited to :household', ['household' => $householdName]) }}

{{ __(':inviter invited you to join :household on Letterbridge as a :role.', [
    'inviter' => $inviterName,
    'household' => $householdName,
    'role' => $role,
]) }}

<x-mail::button :url="$url">
{{ __('Open the invitation') }}
</x-mail::button>

{{ __('This link works once and expires on :date.', ['date' => $expiresAt->isoFormat('LL')]) }}

{{ __('If you were not expecting this, you can ignore this email.') }}
</x-mail::message>
