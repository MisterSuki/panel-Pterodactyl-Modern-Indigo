<?php

use Illuminate\Support\Facades\Route;
use ModernIndigo\Shop\Http\Controllers\AdminShopController;

// /api/admin/extensions/mi-shop/... (root administrators only)
Route::get('/lookups', [AdminShopController::class, 'lookups'])->name('lookups');

Route::get('/offers', [AdminShopController::class, 'offers'])->name('offers');
Route::post('/offers', [AdminShopController::class, 'saveOffer'])->name('offers.store');
Route::post('/offers/bulk', [AdminShopController::class, 'bulkOffers'])->name('offers.bulk');
Route::put('/offers/{offer}', [AdminShopController::class, 'saveOffer'])->whereNumber('offer')->name('offers.update');
Route::delete('/offers/{offer}', [AdminShopController::class, 'deleteOffer'])->whereNumber('offer')->name('offers.delete');

Route::post('/categories', [AdminShopController::class, 'saveCategory'])->name('categories.store');
Route::put('/categories/{category}', [AdminShopController::class, 'saveCategory'])->whereNumber('category')->name('categories.update');
Route::delete('/categories/{category}', [AdminShopController::class, 'deleteCategory'])->whereNumber('category')->name('categories.delete');

Route::post('/generate', [AdminShopController::class, 'generate'])->name('generate');

Route::get('/orders', [AdminShopController::class, 'orders'])->name('orders');
Route::post('/orders/{order}', [AdminShopController::class, 'orderAction'])->whereNumber('order')->name('orders.action');
Route::delete('/orders/{order}', [AdminShopController::class, 'deleteOrder'])->whereNumber('order')->name('orders.delete');

Route::get('/credit', [AdminShopController::class, 'credit'])->name('credit');
Route::post('/credit', [AdminShopController::class, 'adjust'])->name('credit.adjust');

Route::get('/resources', [AdminShopController::class, 'resourceSettings'])->name('resources');
Route::put('/resources', [AdminShopController::class, 'saveResourceSettings'])->name('resources.update');
