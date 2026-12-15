{{-- In a language whose translation no person has checked yet, emails say so, like pages (D19). Markdown: no indentation. --}}
@if (App\Translation\TranslationReview::hasUnreviewed(app()->getLocale()))
*{{ __('Machine translation, not yet reviewed.') }}*

@endif
