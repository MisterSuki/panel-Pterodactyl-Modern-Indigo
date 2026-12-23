<?php

use Illuminate\Support\Facades\Route;
use ModernIndigo\Account\Http\Controllers\RegisterController;

// /register: the form is on the login page; the address of 1.x opens it.
Route::get('/', [RegisterController::class, 'show'])->name('show');
Route::post('/', [RegisterController::class, 'store'])->middleware(['throttle:authentication', 'recaptcha'])->name('store');
