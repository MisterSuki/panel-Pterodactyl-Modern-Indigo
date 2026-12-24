<?php

declare(strict_types=1);

namespace ModernIndigo\Pma;

use Illuminate\Support\Facades\Route;
use ModernIndigo\Pma\Http\Controllers\RedeemController;
use ModernIndigo\Pma\Services\PmaConfig;
use ModernIndigo\Pma\Services\SignOn;
use Pterodactyl\Extensions\ExtensionProvider;

/**
 * phpMyAdmin for Modern Indigo on Pterodactyl 2: the button of the Databases page opens a database already signed in,
 * through the phpMyAdmin the installer of the theme puts next to the panel.
 */
class PmaProvider extends ExtensionProvider
{
    public function register(): void
    {
        $this->app->singleton(PmaConfig::class, fn () => new PmaConfig());
        $this->app->singleton(SignOn::class);
    }

    public function boot(): void
    {
        // /api/client/servers/{server}/extensions/mi-pma, /api/admin/extensions/mi-pma
        $this->registerApiRoutes();

        // The address the sign-in script of phpMyAdmin calls, kept from 1.x so the installed script works unchanged.
        // It has no session and no CSRF token: the shared secret is the proof.
        Route::middleware(['throttle:30,1,mi-pma.extensions.mi-pma.redeem'])->post('/api/phpmyadmin/redeem', RedeemController::class)->name('extensions.mi-pma.redeem');
    }
}
