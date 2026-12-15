<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Translation\TranslationReview;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shows the interface in the signed-in user's language. Guests see the
 * default from config/app.php. Also tells the layout which language the
 * page's text is actually in ($pageLanguage), for its lang attribute, and
 * whether that translation still needs checking ($unreviewedTranslation).
 */
final class SetLocale
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User) {
            App::setLocale($user->locale->value);
        }

        // <html lang> must name the language the text is really in, or screen
        // readers read English text with a Vietnamese or Spanish voice. Until a
        // translation exists for the locale, the text is in the fallback language.
        $locale = App::getLocale();
        $translated = $locale !== config()->string('app.fallback_locale') && $this->hasTranslations($locale);
        View::share('pageLanguage', $translated ? $locale : config()->string('app.fallback_locale'));

        // Pages in a language with unchecked machine translations say so (D19).
        View::share('unreviewedTranslation', $translated && TranslationReview::hasUnreviewed($locale));

        return $next($request);
    }

    private function hasTranslations(string $locale): bool
    {
        return is_file(lang_path("{$locale}.json")) || is_dir(lang_path($locale));
    }
}
