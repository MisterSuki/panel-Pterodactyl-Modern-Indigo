<?php

use Illuminate\Support\Facades\Route;
use ModernIndigo\Support\Http\Controllers\AdminTicketController;
use ModernIndigo\Support\Http\Controllers\ClientScreenController;
use ModernIndigo\Support\Http\Controllers\ClientTicketController;
use ModernIndigo\Support\Http\Controllers\DiscordController;
use ModernIndigo\Support\Http\Middleware\StaffCan;

// /api/client/extensions/mi-support/...
Route::get('/tickets', [ClientTicketController::class, 'index'])->name('tickets');
Route::get('/tickets/unread', [ClientTicketController::class, 'unread'])->name('tickets.unread');
Route::post('/tickets', [ClientTicketController::class, 'store'])->middleware('throttle:6,1,mi-support.tickets.store')->name('tickets.store');
Route::get('/tickets/{ticket}', [ClientTicketController::class, 'show'])->whereNumber('ticket')->name('tickets.show');
Route::get('/tickets/{ticket}/messages', [ClientTicketController::class, 'messages'])->whereNumber('ticket')->name('tickets.messages');
Route::post('/tickets/{ticket}/messages', [ClientTicketController::class, 'reply'])->whereNumber('ticket')->middleware('throttle:20,1,mi-support.tickets.reply')->name('tickets.reply');
Route::post('/tickets/{ticket}/close', [ClientTicketController::class, 'close'])->whereNumber('ticket')->name('tickets.close');
Route::post('/tickets/{ticket}/reopen', [ClientTicketController::class, 'reopen'])->whereNumber('ticket')->name('tickets.reopen');
Route::get('/tickets/{ticket}/transcript', [ClientTicketController::class, 'transcript'])->whereNumber('ticket')->name('tickets.transcript');

Route::get('/discord', [DiscordController::class, 'status'])->name('discord');
Route::delete('/discord', [DiscordController::class, 'unlink'])->name('discord.unlink');

// Somebody of the staff asks to see the screen: the page asks every few seconds.
Route::get('/screen', [ClientScreenController::class, 'show'])->middleware('throttle:120,1,mi-support.screen')->name('screen');
Route::post('/screen/offer', [ClientScreenController::class, 'offer'])->middleware('throttle:20,1,mi-support.screen.offer')->name('screen.offer');
Route::post('/screen/decline', [ClientScreenController::class, 'decline'])->middleware('throttle:20,1,mi-support.screen.decline')->name('screen.decline');
Route::delete('/screen', [ClientScreenController::class, 'stop'])->name('screen.stop');

// The staff whose role (mi-account) gives the tickets: the same as Admin > Tickets, outside the admin area.
Route::prefix('/staff')->name('staff.')->group(function (): void {
    Route::get('/tickets', [AdminTicketController::class, 'index'])->middleware(StaffCan::class.':tickets.view')->name('tickets');
    Route::get('/tickets/{ticket}', [AdminTicketController::class, 'show'])->whereNumber('ticket')->middleware(StaffCan::class.':tickets.view')->name('tickets.show');
    Route::get('/tickets/{ticket}/messages', [AdminTicketController::class, 'messages'])->whereNumber('ticket')->middleware(StaffCan::class.':tickets.view')->name('tickets.messages');
    Route::get('/tickets/{ticket}/transcript', [AdminTicketController::class, 'transcript'])->whereNumber('ticket')->middleware(StaffCan::class.':tickets.view')->name('tickets.transcript');
    Route::post('/tickets/{ticket}/messages', [AdminTicketController::class, 'reply'])->whereNumber('ticket')->middleware([StaffCan::class.':tickets.manage', 'throttle:60,1,mi-support.staff.reply'])->name('tickets.reply');
    Route::patch('/tickets/{ticket}', [AdminTicketController::class, 'update'])->whereNumber('ticket')->middleware(StaffCan::class.':tickets.manage')->name('tickets.update');
});
