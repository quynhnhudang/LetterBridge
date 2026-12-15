<?php

declare(strict_types=1);

use App\Http\Middleware\SetLocale;
use App\Logging\QueryFailureContext;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [SetLocale::class]);

        // Sanctum's token ability checks, used in routes/api.php.
        $middleware->alias([
            'abilities' => CheckAbilities::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Log only safe details of a failed query (docs/SECURITY.md, Logging).
        // Returning false stops Laravel's default report, which logs the full message.
        $exceptions->report(function (QueryException $exception): false {
            Log::error('A database query failed.', QueryFailureContext::from($exception));

            return false;
        });

        // The browser follows redirects inside htmx requests without telling
        // htmx, so an expired session would swap the login page into the
        // status area. Instead, tell htmx to send the whole page to the login.
        $exceptions->render(function (AuthenticationException $exception, Request $request): ?Response {
            if ($request->header('HX-Request') !== 'true') {
                return null;
            }

            return response()->noContent(Response::HTTP_UNAUTHORIZED)->header('HX-Redirect', route('login'));
        });

        // Every API 404 has the same body. Otherwise a missing record ("No query
        // results for model…") and another household's record (denied as not
        // found) would answer differently, telling outsiders which IDs exist.
        $exceptions->render(function (HttpExceptionInterface $exception, Request $request): ?JsonResponse {
            if (! $request->is('api/*') || $exception->getStatusCode() !== Response::HTTP_NOT_FOUND) {
                return null;
            }

            return response()->json(['message' => 'Not found.'], Response::HTTP_NOT_FOUND);
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
