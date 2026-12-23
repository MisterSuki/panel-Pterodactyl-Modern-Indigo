<?php

use Illuminate\Support\Facades\Route;
use ModernIndigo\Support\Http\Controllers\ClientTicketController;
use ModernIndigo\Support\Http\Controllers\DiscordController;

// /api/client/extensions/mi-support/...
Route::get('/tickets', [ClientTicketController::class, 'index'])->name('tickets');
Route::get('/tickets/unread', [ClientTicketController::class, 'unread'])->name('tickets.unread');
Route::post('/tickets', [ClientTicketController::class, 'store'])->middleware('throttle:6,1')->name('tickets.store');
Route::get('/tickets/{ticket}', [ClientTicketController::class, 'show'])->whereNumber('ticket')->name('tickets.show');
Route::get('/tickets/{ticket}/messages', [ClientTicketController::class, 'messages'])->whereNumber('ticket')->name('tickets.messages');
Route::post('/tickets/{ticket}/messages', [ClientTicketController::class, 'reply'])->whereNumber('ticket')->middleware('throttle:20,1')->name('tickets.reply');
Route::post('/tickets/{ticket}/close', [ClientTicketController::class, 'close'])->whereNumber('ticket')->name('tickets.close');
Route::post('/tickets/{ticket}/reopen', [ClientTicketController::class, 'reopen'])->whereNumber('ticket')->name('tickets.reopen');
Route::get('/tickets/{ticket}/transcript', [ClientTicketController::class, 'transcript'])->whereNumber('ticket')->name('tickets.transcript');

Route::get('/discord', [DiscordController::class, 'status'])->name('discord');
Route::delete('/discord', [DiscordController::class, 'unlink'])->name('discord.unlink');
