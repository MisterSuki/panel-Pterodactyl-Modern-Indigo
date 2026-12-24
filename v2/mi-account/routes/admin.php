<?php

use Illuminate\Support\Facades\Route;
use ModernIndigo\Account\Http\Controllers\ImpersonationController;
use ModernIndigo\Account\Http\Controllers\PresenceController;
use ModernIndigo\Account\Http\Controllers\StaffController;

// /api/admin/extensions/mi-account/...
Route::get('/presence', [PresenceController::class, 'online'])->name('presence');
Route::get('/users/{user}/presence', [PresenceController::class, 'user'])->whereNumber('user')->name('users.presence');
Route::post('/users/{user}/impersonate', [ImpersonationController::class, 'start'])->whereNumber('user')->name('users.impersonate');

Route::get('/staff', [StaffController::class, 'index'])->name('staff');
Route::post('/staff/roles', [StaffController::class, 'saveRole'])->name('staff.roles.store');
Route::put('/staff/roles/{role}', [StaffController::class, 'saveRole'])->whereNumber('role')->name('staff.roles.update');
Route::delete('/staff/roles/{role}', [StaffController::class, 'deleteRole'])->whereNumber('role')->name('staff.roles.delete');
Route::post('/staff/members', [StaffController::class, 'addMember'])->name('staff.members.store');
Route::delete('/staff/members/{user}', [StaffController::class, 'removeMember'])->whereNumber('user')->name('staff.members.delete');
