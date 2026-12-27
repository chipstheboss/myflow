<?php

use App\Http\Controllers\ReceiveParcelNewsController;
use Illuminate\Support\Facades\Route;

// Called by the delivery companies that send their news. The connector checks the signature.
Route::post('/livreur/{publicId}/statuts', ReceiveParcelNewsController::class)
    ->middleware('throttle:store')->name('courier.news');
