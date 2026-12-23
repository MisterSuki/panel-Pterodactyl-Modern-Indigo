<?php

use Illuminate\Support\Facades\Route;
use ModernIndigo\Web\Http\Controllers\AdminDomainsController;
use ModernIndigo\Web\Http\Controllers\AdminMailController;
use ModernIndigo\Web\Http\Controllers\AdminWebsitesController;

// /api/admin/extensions/mi-web/... (root administrators only)
Route::get('/domains', [AdminDomainsController::class, 'index'])->name('domains');
Route::post('/domains/zones', [AdminDomainsController::class, 'storeZone'])->name('domains.zones.store');
Route::post('/domains/zones/{zone}', [AdminDomainsController::class, 'updateZone'])->whereNumber('zone')->name('domains.zones.update');
Route::post('/domains/zones/{zone}/toggle', [AdminDomainsController::class, 'toggleZone'])->whereNumber('zone')->name('domains.zones.toggle');
Route::post('/domains/zones/{zone}/test', [AdminDomainsController::class, 'testZone'])->whereNumber('zone')->name('domains.zones.test');
Route::delete('/domains/zones/{zone}', [AdminDomainsController::class, 'deleteZone'])->whereNumber('zone')->name('domains.zones.delete');
Route::post('/domains/settings', [AdminDomainsController::class, 'settings'])->name('domains.settings');
Route::post('/domains/limits', [AdminDomainsController::class, 'serverLimit'])->name('domains.limits');
Route::delete('/domains/subdomains/{subdomain}', [AdminDomainsController::class, 'deleteSubdomain'])->whereNumber('subdomain')->name('domains.subdomains.delete');
Route::delete('/domains/custom/{custom}', [AdminDomainsController::class, 'deleteCustom'])->whereNumber('custom')->name('domains.custom.delete');

Route::get('/websites', [AdminWebsitesController::class, 'index'])->name('websites');
Route::post('/websites/eggs', [AdminWebsitesController::class, 'installEggs'])->name('websites.eggs');
Route::post('/websites/settings', [AdminWebsitesController::class, 'settings'])->name('websites.settings');
Route::post('/websites', [AdminWebsitesController::class, 'create'])->name('websites.store');

Route::get('/mail', [AdminMailController::class, 'index'])->name('mail');
Route::post('/mail/settings', [AdminMailController::class, 'settings'])->name('mail.settings');
Route::post('/mail/token', [AdminMailController::class, 'token'])->name('mail.token');
