<x-layout :title="__('Join a household')">
    @switch($state)
        @case('unavailable')
            <p>{{ __('This invitation has expired or has already been used. Ask the person who invited you to send a new one.') }}</p>
            @break

        @case('guest')
            <p>{{ __(':inviter invited you to join :household as a :role.', [
                'inviter' => $invitation->inviter->name,
                'household' => $invitation->household->name,
                'role' => __($invitation->role->name),
            ]) }}</p>
            <p>{{ __('Log in or create an account with the email address this invitation was sent to. You will come back here afterwards.') }}</p>
            <p>
                <a href="{{ route('login') }}">{{ __('Log in') }}</a>
                ·
                <a href="{{ route('register', ['email' => $invitation->email]) }}">{{ __('Create an account') }}</a>
            </p>
            @break

        @case('unverified')
            <p>{{ __('Please confirm your email address first, using the link we sent you. You will come back here afterwards.') }}</p>
            @break

        @case('wrong-account')
            <p>{{ __('This invitation was sent to a different email address. Log out and sign in with that address to accept it.') }}</p>
            @break

        @case('already-member')
            <p>{{ __('You already belong to a household. Letterbridge supports one household per person for now.') }}</p>
            @break

        @case('ready')
            <p>{{ __(':inviter invited you to join :household as a :role.', [
                'inviter' => $invitation->inviter->name,
                'household' => $invitation->household->name,
                'role' => __($invitation->role->name),
            ]) }}</p>
            <form method="POST" action="{{ $acceptUrl }}">
                @csrf
                <button type="submit">{{ __('Join :household', ['household' => $invitation->household->name]) }}</button>
            </form>
            @break
    @endswitch
</x-layout>
