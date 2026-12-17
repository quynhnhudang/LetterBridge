<x-layout :title="$household->name">
    <p class="muted">{{ __('Time zone') }}: {{ $household->timezone }}</p>

    <p>
        <a href="{{ route('households.obligations.index', $household) }}">{{ __('See deadlines') }}</a>
        @can('viewActivity', $household)
            · <a href="{{ route('households.activity.index', $household) }}">{{ __('See activity') }}</a>
        @endcan
    </p>

    <h2>{{ __('Letters') }}</h2>
    <p><a href="{{ route('households.documents.create', $household) }}">{{ __('Upload a letter') }}</a></p>

    @if ($documents->isEmpty())
        <p class="muted">{{ __('No letters yet.') }}</p>
    @else
        <table>
            <thead>
                <tr>
                    <th>{{ __('File') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th>{{ __('Uploaded') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($documents as $document)
                    <tr>
                        <td>
                            <a href="{{ route('households.documents.download', [$household, $document]) }}">{{ $document->original_name }}</a>
                            <br><span class="muted">{{ Number::fileSize($document->size_bytes) }}</span>
                        </td>
                        <td><a href="{{ route('households.documents.show', [$household, $document]) }}"><x-document-status :status="$document->status" /></a></td>
                        <td>
                            {{ $document->created_at->timezone($household->timezone)->isoFormat('LL') }}
                            @if ($document->uploader)
                                <br><span class="muted">{{ $document->uploader->name }}</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>{{ __('People') }}</h2>
    <table>
        <thead>
            <tr>
                <th>{{ __('Name') }}</th>
                <th>{{ __('Role') }}</th>
                <th>{{ __('Language') }}</th>
                @if ($isHelper)
                    <th><span class="visually-hidden">{{ __('Actions') }}</span></th>
                @endif
            </tr>
        </thead>
        <tbody>
            @foreach ($members as $member)
                <tr>
                    <td>
                        {{ $member->user->name }}<br><span class="muted">{{ $member->timezone }}</span>
                        @unless ($member->reminders_enabled)
                            <br><span class="muted">{{ __('Reminders off') }}</span>
                        @endunless
                    </td>
                    <td>{{ __($member->role->name) }}</td>
                    <td>{{ $member->language->nativeName() }}</td>
                    @if ($isHelper)
                        <td><a href="{{ route('households.members.edit', [$household, $member]) }}">{{ __('Edit') }}<span class="visually-hidden"> {{ $member->user->name }}</span></a></td>
                    @endif
                </tr>
            @endforeach
        </tbody>
    </table>

    @if ($isHelper)
        @if ($invitations->isNotEmpty())
            <h2>{{ __('Waiting to join') }}</h2>
            <ul>
                @foreach ($invitations as $invitation)
                    <li>
                        {{ $invitation->email }} · {{ __($invitation->role->name) }}
                        @if ($invitation->email_failed_at)
                            <span class="field-error">· {{ __('Email couldn\'t be sent. Check the address and invite them again.') }}</span>
                        @else
                            <span class="muted">· {{ __('expires :date', ['date' => $invitation->expires_at->timezone($household->timezone)->isoFormat('LL')]) }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif

        <h2>{{ __('Invite someone') }}</h2>
        <form method="POST" action="{{ route('households.invitations.store', $household) }}" class="stack card">
            @csrf

            <label for="email">{{ __('Their email') }}</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
            <x-field-error name="email" />

            <label for="role">{{ __('Role') }}</label>
            <x-role-select :roles="$roles" :selected="'member'" hint />
            <p class="hint" id="role-hint">{{ __('Helpers review letters and manage the household. Members receive summaries and reminders.') }}</p>
            <x-field-error name="role" />

            <label for="language">{{ __('Their language') }}</label>
            <x-language-select :languages="$languages" />
            <x-field-error name="language" />

            <label for="timezone">{{ __('Their time zone') }}</label>
            <x-timezone-select :timezones="$timezones" :selected="$household->timezone" />
            <x-field-error name="timezone" />

            <button type="submit">{{ __('Send invitation') }}</button>
        </form>
    @endif
</x-layout>
