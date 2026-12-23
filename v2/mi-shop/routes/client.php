<?php

use Illuminate\Support\Facades\Route;
use ModernIndigo\Shop\Http\Controllers\ClientShopController;

// /api/client/extensions/mi-shop/...
Route::get('/', [ClientShopController::class, 'index'])->name('index');
Route::get('/servers', [ClientShopController::class, 'servers'])->name('servers');
Route::post('/buy', [ClientShopController::class, 'buy'])->middleware('throttle:10,1')->name('buy');
Route::post('/renew', [ClientShopController::class, 'renew'])->middleware('throttle:10,1')->name('renew');
Route::post('/cancel', [ClientShopController::class, 'cancel'])->middleware('throttle:10,1')->name('cancel');
Route::post('/topup', [ClientShopController::class, 'topup'])->middleware('throttle:10,1')->name('topup');
Route::post('/custom', [ClientShopController::class, 'createCustom'])->middleware('throttle:5,1')->name('custom');
Route::post('/invoices/{invoice}/pay', [ClientShopController::class, 'payInvoice'])->whereNumber('invoice')->middleware('throttle:10,1')->name('invoices.pay');
