<?php

use App\Http\Controllers\Api\DocumentIndexController;
use App\Http\Controllers\Api\DocumentShowController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Stateless, rate-limited JSON endpoints under /api, read by other LDraw.org
| sites such as the CMS.
|
*/

Route::prefix('documents')->name('api.documents.')->group(function () {
    Route::get('/', DocumentIndexController::class)->name('index');
    Route::get('/{document_category}/{document}', DocumentShowController::class)->name('show')->scopeBindings();
});
