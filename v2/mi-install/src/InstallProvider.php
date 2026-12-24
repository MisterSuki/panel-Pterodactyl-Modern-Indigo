<?php

declare(strict_types=1);

namespace ModernIndigo\Install;

use ModernIndigo\Install\Console\InstallDatabaseHostCommand;
use ModernIndigo\Install\Console\InstallWingsCommand;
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
    }
}
