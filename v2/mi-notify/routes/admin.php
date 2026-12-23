<?php

use Illuminate\Support\Facades\Route;
use ModernIndigo\Notify\Http\Controllers\AdminAnnouncementController;

// /api/admin/extensions/mi-notify/...
Route::get('/announcements', [AdminAnnouncementController::class, 'index'])->name('announcements');
Route::post('/announcements', [AdminAnnouncementController::class, 'store'])->name('announcements.store');
Route::delete('/announcements/{id}', [AdminAnnouncementController::class, 'destroy'])->whereNumber('id')->name('announcements.destroy');
Route::put('/status', [AdminAnnouncementController::class, 'saveStatus'])->name('status.save');
Route::post('/maintenances', [AdminAnnouncementController::class, 'storeMaintenance'])->name('maintenances.store');
Route::post('/maintenances/{id}/end', [AdminAnnouncementController::class, 'endMaintenance'])->whereNumber('id')->name('maintenances.end');
Route::delete('/maintenances/{id}', [AdminAnnouncementController::class, 'destroyMaintenance'])->whereNumber('id')->name('maintenances.destroy');
