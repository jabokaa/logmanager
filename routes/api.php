<?php

use App\Http\Controllers\Api\MarketplaceEventController;
use Illuminate\Support\Facades\Route;

Route::post('/marketplace/events', [MarketplaceEventController::class, 'store'])
    ->name('marketplace.events.store');
