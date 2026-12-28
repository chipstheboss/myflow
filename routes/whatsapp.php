<?php

use App\Http\Controllers\WhatsappController;
use Illuminate\Support\Facades\Route;

// Called by Meta, for each seller's own number.
Route::middleware('throttle:whatsapp')->controller(WhatsappController::class)->group(function () {
    Route::get('/whatsapp/{publicId}', 'verify')->name('whatsapp.news');
    Route::post('/whatsapp/{publicId}', 'receive');
});
