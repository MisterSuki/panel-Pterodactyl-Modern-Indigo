<?php

use Illuminate\Support\Facades\Route;
use ModernIndigo\Vps\Http\Controllers\AdminProxmoxController;

// /api/admin/extensions/mi-vps/... (root administrators only)
Route::get('/proxmox', [AdminProxmoxController::class, 'index'])->name('proxmox');
Route::post('/proxmox/mini-vps', [AdminProxmoxController::class, 'installMiniVps'])->name('proxmox.mini');
Route::post('/proxmox/hosts', [AdminProxmoxController::class, 'store'])->name('proxmox.hosts.store');
Route::get('/proxmox/hosts/{host}', [AdminProxmoxController::class, 'overview'])->whereNumber('host')->name('proxmox.hosts.overview');
Route::post('/proxmox/hosts/{host}', [AdminProxmoxController::class, 'update'])->whereNumber('host')->name('proxmox.hosts.update');
Route::delete('/proxmox/hosts/{host}', [AdminProxmoxController::class, 'delete'])->whereNumber('host')->name('proxmox.hosts.delete');
Route::post('/proxmox/hosts/{host}/test', [AdminProxmoxController::class, 'test'])->whereNumber('host')->name('proxmox.hosts.test');
Route::post('/proxmox/hosts/{host}/assign', [AdminProxmoxController::class, 'assign'])->whereNumber('host')->name('proxmox.hosts.assign');
Route::post('/proxmox/hosts/{host}/vms', [AdminProxmoxController::class, 'create'])->whereNumber('host')->name('proxmox.hosts.create');
Route::post('/proxmox/hosts/{host}/ips', [AdminProxmoxController::class, 'addIps'])->whereNumber('host')->name('proxmox.hosts.ips');
Route::delete('/proxmox/ips/{ip}', [AdminProxmoxController::class, 'deleteIp'])->whereNumber('ip')->name('proxmox.ips.delete');
Route::post('/proxmox/vms/{vm}/retry', [AdminProxmoxController::class, 'retry'])->whereNumber('vm')->name('proxmox.vms.retry');
Route::post('/proxmox/vms/{vm}/unassign', [AdminProxmoxController::class, 'unassign'])->whereNumber('vm')->name('proxmox.vms.unassign');
Route::delete('/proxmox/vms/{vm}', [AdminProxmoxController::class, 'destroy'])->whereNumber('vm')->name('proxmox.vms.delete');
