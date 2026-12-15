<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

/*
 * Fortify registers its own routes: login, logout, register,
 * forgot-password, reset-password and email verification.
 */

Route::redirect('/', '/dashboard');

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::view('/dashboard', 'dashboard')->name('dashboard');
});
