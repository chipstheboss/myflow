<?php

use App\Http\Controllers\ReceiveOrderController;
use Illuminate\Support\Facades\Route;

// Called by the store itself, under /boutique. Every request is signed.
Route::post('/{publicId}/commandes', ReceiveOrderController::class)
    ->middleware('throttle:store')->name('store.orders');
