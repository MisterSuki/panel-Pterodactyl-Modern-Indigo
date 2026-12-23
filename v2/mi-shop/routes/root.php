<?php

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;
use ModernIndigo\Shop\Http\Controllers\PaymentController;

// /shop/return/{provider}: where the person lands after paying.
Route::get('/return/{provider}', [PaymentController::class, 'return'])
    ->whereIn('provider', ['stripe', 'paypal', 'sumup'])
    ->middleware('auth')
    ->name('return');

// /shop/webhooks/{provider}: the calls of the providers. They cannot carry the panel's CSRF token; each is checked on
// its own (the signature of Stripe; for SumUp, the payment is asked from SumUp itself).
Route::post('/webhooks/stripe', [PaymentController::class, 'stripe'])->withoutMiddleware(PreventRequestForgery::class)->name('webhooks.stripe');
Route::post('/webhooks/sumup', [PaymentController::class, 'sumup'])->withoutMiddleware(PreventRequestForgery::class)->name('webhooks.sumup');
