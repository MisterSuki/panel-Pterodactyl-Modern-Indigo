<?php

declare(strict_types=1);

namespace ModernIndigo\Install;

use ModernIndigo\Install\Console\InstallDatabaseHostCommand;
use Illuminate\Support\Facades\Route;
use ModernIndigo\Install\Console\InstallWingsCommand;
use ModernIndigo\Install\Http\Controllers\RegisterDatabaseHostController;
use ModernIndigo\Install\Http\Controllers\RegisterNodeController;
use ModernIndigo\Install\Services\PanelKey;
use Pterodactyl\Extensions\ExtensionProvider;

/**
 * The installations of the administration of 1.x on Pterodactyl 2: Wings on the machine of a node, and a database host
 * (MariaDB), over SSH, with the log followed on the page.
 */
class InstallProvider extends ExtensionProvider
{
    public function register(): void
    {
        $this->app->singleton(PanelKey::class, fn () => new PanelKey());
    }

    public function boot(): void
    {
        $this->loadExtensionTranslations();
        $this->registerApiRoutes();
        $this->registerCommands([InstallWingsCommand::class, InstallDatabaseHostCommand::class]);

        // Called by the installer on the machine of the databases (the command of Admin > Database Hosts). No session
        // and no CSRF token: the token of the command is the proof.
        Route::middleware(['throttle:10,1,mi-install.database.register'])->post('/api/mi-install/database-host', RegisterDatabaseHostController::class)->name('extensions.mi-install.database.register');
        Route::middleware(['throttle:10,1,mi-install.node.register'])->post('/api/mi-install/node', RegisterNodeController::class)->name('extensions.mi-install.node.register');
    }
}
