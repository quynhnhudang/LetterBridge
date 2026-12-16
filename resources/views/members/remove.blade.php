<x-layout :title="__('Remove :name from the household?', ['name' => $member->user->name])">
    <p>{{ __(':name will no longer see letters or deadlines in this household and will stop getting reminders. Letters already uploaded stay in the household.', ['name' => $member->user->name]) }}</p>

    <form method="POST" action="{{ route('households.members.destroy', [$household, $member]) }}" class="stack">
        @csrf
        @method('DELETE')
        <x-field-error name="member" />
        <button type="submit" class="danger" @error('member') aria-describedby="member-error" @enderror>{{ __('Remove :name', ['name' => $member->user->name]) }}</button>
    </form>

    <p><a href="{{ route('households.members.edit', [$household, $member]) }}">{{ __('Cancel, keep :name', ['name' => $member->user->name]) }}</a></p>
</x-layout>
