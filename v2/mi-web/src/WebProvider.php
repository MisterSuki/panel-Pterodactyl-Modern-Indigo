<?php

declare(strict_types=1);

namespace ModernIndigo\Web;

use Illuminate\Console\Scheduling\Schedule;
use ModernIndigo\Web\Console\MonitorCommand;
use ModernIndigo\Web\Services\WebSettings;
use Pterodactyl\Extensions\ExtensionProvider;

/**
 * Websites, domains and email for Modern Indigo on Pterodactyl 2: the subdomains and own domains of the servers, the
 * websites (domain, HTTPS through the web agent of each node, CMS in one click, watch) and their mailboxes.
 */
class WebProvider extends ExtensionProvider
{
    public function register(): void
    {
        $this->app->singleton(WebSettings::class);
    }

    public function boot(): void
    {
        $this->loadExtensionTranslations();

        // /api/client/extensions/mi-web, /api/client/servers/{server}/extensions/mi-web and /api/admin/extensions/mi-web
        $this->registerApiRoutes();
        // /web-agent/... (web agent of each node) and /mail-agent/... (mail agent)
        $this->registerRootRoutes($this->extensionPath('routes', 'web-agent.php'), 'web-agent');
        $this->registerRootRoutes($this->extensionPath('routes', 'mail-agent.php'), 'mail-agent');

        $this->registerCommands([MonitorCommand::class]);
        $this->registerSchedule(function (Schedule $schedule): void {
            $schedule->command('mi-web:monitor')->everyFiveMinutes()->withoutOverlapping();
        });
    }
}
