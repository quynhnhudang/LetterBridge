{{-- What happened in the household, newest first. Helpers only. --}}
<x-layout :title="__('Activity')">
    <p><a href="{{ route('households.show', $household) }}">{{ __('Back to :household', ['household' => $household->name]) }}</a></p>

    <p class="muted">{{ __('Everything people did in this household, and what Letterbridge did with your letters, newest first. Times are in the household\'s time zone.') }}</p>

    @if ($entries === [])
        <p class="muted">{{ __('Nothing here yet.') }}</p>
    @else
        <ol class="activity">
            @foreach ($entries as $entry)
                <li>
                    <time datetime="{{ $entry->at->toIso8601String() }}" class="muted">{{ $entry->at->isoFormat('LLL') }}</time><br>
                    {{ $entry->sentence }}
                    @if ($entry->viaApi)
                        <span class="muted">({{ __('through the API') }})</span>
                    @endif
                    @if ($entry->link)
                        <a href="{{ $entry->link->url }}">{{ $entry->link->text }}</a>
                    @endif
                </li>
            @endforeach
        </ol>
    @endif

    @if ($page->hasPages())
        <nav aria-label="{{ __('More activity') }}">
            <ul class="tabs">
                @if ($page->previousPageUrl())
                    <li><a href="{{ $page->previousPageUrl() }}" rel="prev">{{ __('Newer') }}</a></li>
                @endif
                @if ($page->nextPageUrl())
                    <li><a href="{{ $page->nextPageUrl() }}" rel="next">{{ __('Older') }}</a></li>
                @endif
            </ul>
        </nav>
    @endif
</x-layout>
