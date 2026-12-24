<?php

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;
use ModernIndigo\Assistant\Http\Controllers\McpController;

// /mcp/<secret>: the connector of the Claude app. Claude cannot carry the CSRF token of the panel: the secret of the
// link (48 characters, only its sha256 is kept) is the authentication.
Route::post('/{token}', [McpController::class, 'handle'])->where('token', '[A-Za-z0-9]{48}')
    ->withoutMiddleware(PreventRequestForgery::class)->middleware('throttle:180,1,mi-assistant.mcp')->name('mcp');
Route::match(['get', 'delete'], '/{token}', [McpController::class, 'stream'])->where('token', '[A-Za-z0-9]{48}')
    ->withoutMiddleware(PreventRequestForgery::class)->name('mcp.stream');
