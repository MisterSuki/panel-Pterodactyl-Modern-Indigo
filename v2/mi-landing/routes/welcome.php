<?php

use Illuminate\Support\Facades\Route;
use ModernIndigo\Landing\Http\Controllers\LandingController;

// /welcome: the home page, for everybody (signed in or not).
Route::get('/', LandingController::class)->name('show');
