<?php

declare(strict_types=1);

use App\Http\Controllers\Api\DocumentController;
use App\Http\Controllers\Api\HouseholdController;
use App\Http\Controllers\Api\ObligationController;
use Illuminate\Support\Facades\Route;

/*
 * The API (D23, docs/API.md): deadlines and letter statuses only, for
 * personal access tokens (Sanctum), never the browser session. Every route
 * checks the token's ability, then the same policies as the web pages.
 */

Route::prefix('v1')->name('api.')->middleware(['auth:sanctum', 'throttle:api'])->group(function (): void {
    Route::get('/households', [HouseholdController::class, 'index'])
        ->name('households.index')
        ->middleware('abilities:obligations:read');

    // scopeBindings(): {obligation} and {document} must belong to {household}, or the route returns 404.
    Route::prefix('/households/{household}')->name('households.')->scopeBindings()->group(function (): void {
        Route::middleware('abilities:obligations:read')->group(function (): void {
            Route::get('/obligations', [ObligationController::class, 'index'])
                ->name('obligations.index')
                ->can('view', 'household');

            Route::get('/obligations/{obligation}', [ObligationController::class, 'show'])
                ->name('obligations.show')
                ->whereUuid('obligation')
                ->can('view', 'household');

            Route::get('/documents/{document}', [DocumentController::class, 'show'])
                ->name('documents.show')
                ->whereUuid('document')
                ->can('view', 'document');
        });

        Route::middleware('abilities:obligations:write')->group(function (): void {
            Route::post('/obligations/{obligation}/done', [ObligationController::class, 'done'])
                ->name('obligations.done')
                ->can('markDone', 'obligation');

            Route::post('/obligations/{obligation}/dismiss', [ObligationController::class, 'dismiss'])
                ->name('obligations.dismiss')
                ->can('dismiss', 'obligation');
        });
    });
});
