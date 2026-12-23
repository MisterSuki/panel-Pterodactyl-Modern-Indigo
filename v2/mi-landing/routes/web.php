<?php

use Illuminate\Support\Facades\Route;
use ModernIndigo\Landing\Http\Controllers\ManifestController;

// /extensions/mi-landing/...: the manifest of the panel as an app, public.
Route::get('/manifest.webmanifest', ManifestController::class)->name('manifest');
