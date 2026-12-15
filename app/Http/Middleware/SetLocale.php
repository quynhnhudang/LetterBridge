<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shows the interface in the signed-in user's language. Guests see the
 * default from config/app.php. Also tells the layout which language the
 * page's text is actually in ($pageLanguage), for its lang attribute.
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
        View::share('pageLanguage', $this->hasTranslations($locale) ? $locale : config()->string('app.fallback_locale'));

        return $next($request);
    }

    private function hasTranslations(string $locale): bool
    {
        return is_file(lang_path("{$locale}.json")) || is_dir(lang_path($locale));
    }
}
