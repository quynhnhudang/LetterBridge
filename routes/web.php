<?php

declare(strict_types=1);

use App\Http\Controllers\AcceptInvitationController;
use App\Http\Controllers\ActivityController;
use App\Http\Controllers\ApiTokenController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\DocumentDownloadController;
use App\Http\Controllers\DocumentReopenController;
use App\Http\Controllers\DocumentRetryController;
use App\Http\Controllers\DocumentReviewController;
use App\Http\Controllers\HouseholdController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\MembershipController;
use App\Http\Controllers\ObligationController;
use App\Models\Household;
use Illuminate\Support\Facades\Route;

/*
 * Fortify registers its own routes: login, logout, register,
 * forgot-password, reset-password and email verification.
 */

Route::redirect('/', '/dashboard');

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    // Each person's own API tokens; another person's token ID is a 404.
    Route::get('/settings/api-tokens', [ApiTokenController::class, 'index'])->name('api-tokens.index');
    Route::post('/settings/api-tokens', [ApiTokenController::class, 'store'])->name('api-tokens.store');
    Route::delete('/settings/api-tokens/{token}', [ApiTokenController::class, 'destroy'])
        ->name('api-tokens.destroy')
        ->whereNumber('token');

    Route::get('/households/create', [HouseholdController::class, 'create'])
        ->name('households.create')
        ->can('create', Household::class);

    Route::post('/households', [HouseholdController::class, 'store'])
        ->name('households.store')
        ->can('create', Household::class);

    Route::get('/households/{household}', [HouseholdController::class, 'show'])
        ->name('households.show')
        ->can('view', 'household');

    // scopeBindings(): {member} and {document} must belong to {household}, or the route returns 404.
    Route::prefix('/households/{household}')
        ->name('households.')
        ->scopeBindings()
        ->group(function (): void {
            Route::can('manageMembers', 'household')->group(function (): void {
                Route::post('/invitations', [InvitationController::class, 'store'])
                    ->name('invitations.store')
                    ->middleware('throttle:invitations');

                Route::get('/members/{member}/edit', [MembershipController::class, 'edit'])->name('members.edit');
                Route::patch('/members/{member}', [MembershipController::class, 'update'])->name('members.update');
                Route::get('/members/{member}/remove', [MembershipController::class, 'confirmRemoval'])->name('members.remove');
                Route::delete('/members/{member}', [MembershipController::class, 'destroy'])->name('members.destroy');
            });

            Route::can('uploadDocuments', 'household')->group(function (): void {
                Route::get('/documents/create', [DocumentController::class, 'create'])->name('documents.create');
                Route::post('/documents', [DocumentController::class, 'store'])
                    ->name('documents.store')
                    ->middleware('throttle:uploads');
            });

            Route::get('/documents/{document}', [DocumentController::class, 'show'])
                ->name('documents.show')
                ->whereUuid('document')
                ->can('view', 'document');

            // Polled by the document page while the letter is being read.
            Route::get('/documents/{document}/status', [DocumentController::class, 'status'])
                ->name('documents.status')
                ->can('view', 'document');

            // Shares the upload limit: each retry runs the reading tools again.
            Route::post('/documents/{document}/retry', DocumentRetryController::class)
                ->name('documents.retry')
                ->middleware('throttle:uploads')
                ->can('retry', 'document');

            Route::can('review', 'document')->group(function (): void {
                Route::get('/documents/{document}/review', [DocumentReviewController::class, 'edit'])->name('documents.review');
                Route::post('/documents/{document}/review', [DocumentReviewController::class, 'update'])->name('documents.confirm');
            });

            Route::can('reopen', 'document')->group(function (): void {
                Route::get('/documents/{document}/reopen', [DocumentReopenController::class, 'create'])->name('documents.reopen');
                Route::post('/documents/{document}/reopen', [DocumentReopenController::class, 'store'])->name('documents.reopen.store');
            });

            Route::get('/documents/{document}/download', DocumentDownloadController::class)
                ->name('documents.download')
                ->can('download', 'document');

            Route::get('/obligations', [ObligationController::class, 'index'])
                ->name('obligations.index')
                ->can('view', 'household');

            Route::post('/obligations/{obligation}/done', [ObligationController::class, 'done'])
                ->name('obligations.done')
                ->can('markDone', 'obligation');

            Route::post('/obligations/{obligation}/dismiss', [ObligationController::class, 'dismiss'])
                ->name('obligations.dismiss')
                ->can('dismiss', 'obligation');

            Route::get('/activity', ActivityController::class)
                ->name('activity.index')
                ->can('viewActivity', 'household');
        });
});

// Reached from the invitation email. Guests may open the link; accepting needs an account.
Route::middleware('signed')->group(function (): void {
    Route::get('/invitations/{invitation}', [AcceptInvitationController::class, 'show'])
        ->name('invitations.show');

    Route::post('/invitations/{invitation}', [AcceptInvitationController::class, 'store'])
        ->name('invitations.accept')
        ->middleware(['auth', 'verified']);
});
