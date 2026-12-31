<?php

use Illuminate\Support\Facades\Route;

Route::get('/daily-digest', function () {
    return new App\Mail\DailyDigest(auth()->user());
});

Route::get('/weekly-errors-digest', function () {
    return new App\Mail\WeeklyErrorsDigest(auth()->user());
});

Route::view('/test-table', 'tracker.testtable');
