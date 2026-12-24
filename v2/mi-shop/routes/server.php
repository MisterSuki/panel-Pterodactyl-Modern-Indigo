<?php

use Illuminate\Support\Facades\Route;
use ModernIndigo\Shop\Http\Controllers\ClientShopController;

// /api/client/servers/{server}/extensions/mi-shop/...
Route::get('/resources', [ClientShopController::class, 'resources'])->name('resources');
Route::put('/resources', [ClientShopController::class, 'updateResources'])->middleware('throttle:10,1,mi-shop.resources.update')->name('resources.update');
