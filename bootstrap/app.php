<?php

declare(strict_types=1);

use App\Http\Middleware\SetLocale;
use App\Logging\QueryFailureContext;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [SetLocale::class]);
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

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
