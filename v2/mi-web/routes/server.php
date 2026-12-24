<?php

use Illuminate\Support\Facades\Route;
use ModernIndigo\Web\Http\Controllers\MailController;
use ModernIndigo\Web\Http\Controllers\SubdomainController;
use ModernIndigo\Web\Http\Controllers\WebsiteController;

// /api/client/servers/{server}/extensions/mi-web/...
Route::prefix('/subdomains')->group(function () {
    Route::get('/', [SubdomainController::class, 'index'])->name('subdomains');
    Route::post('/', [SubdomainController::class, 'store'])->middleware('throttle:10,1,mi-web.subdomains.store')->name('subdomains.store');
    Route::post('/custom', [SubdomainController::class, 'storeCustom'])->middleware('throttle:10,1,mi-web.subdomains.custom.store')->name('subdomains.custom.store');
    Route::post('/custom/{custom}', [SubdomainController::class, 'updateCustom'])->whereNumber('custom')->name('subdomains.custom.update');
    Route::post('/custom/{custom}/verify', [SubdomainController::class, 'verifyCustom'])->whereNumber('custom')->middleware('throttle:10,1,mi-web.subdomains.custom.verify')->name('subdomains.custom.verify');
    Route::delete('/custom/{custom}', [SubdomainController::class, 'deleteCustom'])->whereNumber('custom')->name('subdomains.custom.delete');
    Route::post('/{subdomain}', [SubdomainController::class, 'update'])->whereNumber('subdomain')->name('subdomains.update');
    Route::delete('/{subdomain}', [SubdomainController::class, 'delete'])->whereNumber('subdomain')->name('subdomains.delete');
});

Route::prefix('/web')->group(function () {
    Route::get('/', [WebsiteController::class, 'index'])->name('web');
    Route::get('/status', [WebsiteController::class, 'status'])->name('web.status');
    Route::get('/monitor', [WebsiteController::class, 'monitor'])->name('web.monitor');
    Route::get('/kind', [WebsiteController::class, 'kind'])->name('web.kind');
    Route::post('/kind', [WebsiteController::class, 'switchKind'])->middleware('throttle:10,1,mi-web.web.kind.update')->name('web.kind.update');
    Route::post('/domains', [WebsiteController::class, 'addDomain'])->middleware('throttle:10,1,mi-web.web.domains.store')->name('web.domains.store');
    Route::post('/subdomains', [WebsiteController::class, 'addSubdomain'])->middleware('throttle:10,1,mi-web.web.subdomains.store')->name('web.subdomains.store');
    Route::post('/domains/{domain}/check', [WebsiteController::class, 'checkDomain'])->whereNumber('domain')->middleware('throttle:10,1,mi-web.web.domains.check')->name('web.domains.check');
    Route::delete('/domains/{domain}', [WebsiteController::class, 'deleteDomain'])->whereNumber('domain')->name('web.domains.delete');
    Route::post('/install', [WebsiteController::class, 'install'])->middleware('throttle:5,1,mi-web.web.install')->name('web.install');
    Route::post('/uninstall', [WebsiteController::class, 'uninstall'])->middleware('throttle:5,1,mi-web.web.uninstall')->name('web.uninstall');
});

Route::prefix('/mail')->group(function () {
    Route::get('/', [MailController::class, 'index'])->name('mail');
    Route::post('/check', [MailController::class, 'check'])->middleware('throttle:10,1,mi-web.mail.check')->name('mail.check');
    Route::post('/enable', [MailController::class, 'enable'])->name('mail.enable');
    Route::post('/disable', [MailController::class, 'disable'])->name('mail.disable');
    Route::post('/boxes', [MailController::class, 'store'])->middleware('throttle:10,1,mi-web.mail.boxes.store')->name('mail.boxes.store');
    Route::post('/boxes/{box}/password', [MailController::class, 'password'])->whereNumber('box')->middleware('throttle:10,1,mi-web.mail.boxes.password')->name('mail.boxes.password');
    Route::delete('/boxes/{box}', [MailController::class, 'delete'])->whereNumber('box')->name('mail.boxes.delete');
});
