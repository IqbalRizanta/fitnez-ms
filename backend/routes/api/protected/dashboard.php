<?php

use App\Features\Dashboard\Controllers\DashboardController;
use App\Http\Middleware\EnsureRole;
use Illuminate\Support\Facades\Route;

Route::middleware(EnsureRole::class.':admin')->group(function () {
    Route::get('/dashboard/summary', [DashboardController::class, 'summary']);
    Route::get('/dashboard/stream', [DashboardController::class, 'stream']);
});
