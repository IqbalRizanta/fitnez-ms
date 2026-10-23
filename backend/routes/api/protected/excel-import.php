<?php

use App\Features\Excel\Controllers\ExcelImportController;
use App\Http\Middleware\EnsureRole;
use Illuminate\Support\Facades\Route;

Route::post('/excel/import', [ExcelImportController::class, 'upload'])
    ->middleware(EnsureRole::class.':admin');
