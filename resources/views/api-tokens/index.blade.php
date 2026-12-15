{{-- A person's own API tokens. The secret is shown only once, when created. --}}
<x-layout :title="__('API tokens')">
    <p>{{ __('A token lets a program you trust, such as a script or a phone shortcut, see your household\'s deadlines without your password. Treat it like a password: anyone who has it can do what it allows. Tokens stop working after 90 days.') }}</p>

    @if (! $inHousehold)
        <p class="muted">{{ __('You need to be in a household before you can create a token.') }}</p>
    @else
        <h2>{{ __('Create a token') }}</h2>
        <form method="POST" action="{{ route('api-tokens.store') }}" class="stack">
            @csrf

            <label for="name">{{ __('Token name') }}</label>
            <input id="name" name="name" type="text" value="{{ old('name') }}" maxlength="100" required @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
            <x-field-error name="name" />

            <fieldset @error('abilities') aria-invalid="true" aria-describedby="abilities-error" @enderror>
                <legend>{{ __('What may it do?') }}</legend>
                @foreach ($abilities as $ability)
                    <label class="inline">
                        <input type="checkbox" name="abilities[]" value="{{ $ability->value }}" @checked(in_array($ability->value, (array) old('abilities', [App\Api\TokenAbility::ReadObligations->value]), true))>
                        {{ $ability->label() }}
                    </label>
                @endforeach
            </fieldset>
            <x-field-error name="abilities" />

            <button type="submit">{{ __('Create token') }}</button>
        </form>
    @endif

    <h2>{{ __('Your tokens') }}</h2>
    @if ($tokens->isEmpty())
        <p class="muted">{{ __('No tokens yet.') }}</p>
    @else
        <table>
            <thead>
                <tr>
                    <th>{{ __('Name') }}</th>
                    <th>{{ __('Last used') }}</th>
                    <th>{{ __('Stops working') }}</th>
                    <th><span class="visually-hidden">{{ __('Actions') }}</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($tokens as $token)
                    <tr>
                        <td>
                            {{ $token->name }}
                            <br><span class="muted">{{ implode(', ', array_map(fn (string $ability): string => App\Api\TokenAbility::tryFrom($ability)?->label() ?? $ability, $token->abilities)) }}</span>
                        </td>
                        <td>{{ $token->last_used_at?->isoFormat('LL') ?? __('Never') }}</td>
                        <td>{{ $token->expires_at?->isoFormat('LL') }}</td>
                        <td>
                            <form method="POST" action="{{ route('api-tokens.destroy', $token->id) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="secondary">{{ __('Revoke') }}<span class="visually-hidden">: {{ $token->name }}</span></button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</x-layout>
