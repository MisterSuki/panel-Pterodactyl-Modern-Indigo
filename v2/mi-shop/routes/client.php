<?php

use Illuminate\Support\Facades\Route;
use ModernIndigo\Shop\Http\Controllers\AdminShopController;
use ModernIndigo\Shop\Http\Controllers\ClientShopController;
use ModernIndigo\Shop\Http\Middleware\StaffCan;

// /api/client/extensions/mi-shop/...
Route::get('/', [ClientShopController::class, 'index'])->name('index');
Route::get('/servers', [ClientShopController::class, 'servers'])->name('servers');
Route::post('/buy', [ClientShopController::class, 'buy'])->middleware('throttle:10,1,mi-shop.buy')->name('buy');
Route::post('/renew', [ClientShopController::class, 'renew'])->middleware('throttle:10,1,mi-shop.renew')->name('renew');
Route::post('/cancel', [ClientShopController::class, 'cancel'])->middleware('throttle:10,1,mi-shop.cancel')->name('cancel');
Route::post('/topup', [ClientShopController::class, 'topup'])->middleware('throttle:10,1,mi-shop.topup')->name('topup');
Route::post('/custom', [ClientShopController::class, 'createCustom'])->middleware('throttle:5,1,mi-shop.custom')->name('custom');
Route::post('/invoices/{invoice}/pay', [ClientShopController::class, 'payInvoice'])->whereNumber('invoice')->middleware('throttle:10,1,mi-shop.invoices.pay')->name('invoices.pay');

// The staff whose role (mi-account) gives the shop: the same as the shop pages of the admin, outside the admin area.
// The prices of the resources and the keys of the payment providers stay for the root administrators.
Route::prefix('/staff')->name('staff.')->group(function (): void {
    $view = StaffCan::class.':shop.view';
    $manage = StaffCan::class.':shop.manage';
    Route::get('/lookups', [AdminShopController::class, 'lookups'])->middleware($view)->name('lookups');
    Route::get('/offers', [AdminShopController::class, 'offers'])->middleware($view)->name('offers');
    Route::get('/orders', [AdminShopController::class, 'orders'])->middleware($view)->name('orders');
    Route::get('/credit', [AdminShopController::class, 'credit'])->middleware($view)->name('credit');
    Route::post('/offers', [AdminShopController::class, 'saveOffer'])->middleware($manage)->name('offers.store');
    Route::post('/offers/bulk', [AdminShopController::class, 'bulkOffers'])->middleware($manage)->name('offers.bulk');
    Route::put('/offers/{offer}', [AdminShopController::class, 'saveOffer'])->whereNumber('offer')->middleware($manage)->name('offers.update');
    Route::delete('/offers/{offer}', [AdminShopController::class, 'deleteOffer'])->whereNumber('offer')->middleware($manage)->name('offers.delete');
    Route::post('/categories', [AdminShopController::class, 'saveCategory'])->middleware($manage)->name('categories.store');
    Route::put('/categories/{category}', [AdminShopController::class, 'saveCategory'])->whereNumber('category')->middleware($manage)->name('categories.update');
    Route::delete('/categories/{category}', [AdminShopController::class, 'deleteCategory'])->whereNumber('category')->middleware($manage)->name('categories.delete');
    Route::post('/generate', [AdminShopController::class, 'generate'])->middleware($manage)->name('generate');
    Route::post('/orders/{order}', [AdminShopController::class, 'orderAction'])->whereNumber('order')->middleware($manage)->name('orders.action');
    Route::delete('/orders/{order}', [AdminShopController::class, 'deleteOrder'])->whereNumber('order')->middleware($manage)->name('orders.delete');
    Route::post('/credit', [AdminShopController::class, 'adjust'])->middleware([$manage, 'throttle:30,1,mi-shop.staff.credit'])->name('credit.adjust');
});
