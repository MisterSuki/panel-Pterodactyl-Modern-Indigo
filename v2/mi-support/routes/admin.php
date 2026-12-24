<?php

use Illuminate\Support\Facades\Route;
use ModernIndigo\Support\Http\Controllers\AdminDiscordController;
use ModernIndigo\Support\Http\Controllers\AdminScreenController;
use ModernIndigo\Support\Http\Controllers\AdminTicketController;

// /api/admin/extensions/mi-support/... (root administrators only)
Route::get('/tickets', [AdminTicketController::class, 'index'])->name('tickets');
Route::get('/tickets/{ticket}', [AdminTicketController::class, 'show'])->whereNumber('ticket')->name('tickets.show');
Route::get('/tickets/{ticket}/messages', [AdminTicketController::class, 'messages'])->whereNumber('ticket')->name('tickets.messages');
Route::post('/tickets/{ticket}/messages', [AdminTicketController::class, 'reply'])->whereNumber('ticket')->name('tickets.reply');
Route::patch('/tickets/{ticket}', [AdminTicketController::class, 'update'])->whereNumber('ticket')->name('tickets.update');
Route::get('/tickets/{ticket}/transcript', [AdminTicketController::class, 'transcript'])->whereNumber('ticket')->name('tickets.transcript');

Route::get('/discord', [AdminDiscordController::class, 'show'])->name('discord');
Route::post('/discord/commands', [AdminDiscordController::class, 'registerCommands'])->name('discord.commands');
Route::post('/discord/test', [AdminDiscordController::class, 'test'])->name('discord.test');

// Watching the screen of a person who agreed to share it.
Route::post('/screen/{user}', [AdminScreenController::class, 'request'])->whereNumber('user')->middleware('throttle:20,1,mi-support.screen.request')->name('screen.request');
Route::get('/screen/{user}', [AdminScreenController::class, 'show'])->whereNumber('user')->middleware('throttle:120,1,mi-support.screen.show')->name('screen.show');
Route::post('/screen/{user}/answer', [AdminScreenController::class, 'answer'])->whereNumber('user')->middleware('throttle:20,1,mi-support.screen.answer')->name('screen.answer');
Route::delete('/screen/{user}', [AdminScreenController::class, 'stop'])->whereNumber('user')->name('screen.stop');
