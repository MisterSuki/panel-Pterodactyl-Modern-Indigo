<?php

declare(strict_types=1);

namespace ModernIndigo\Notify;

use Illuminate\Console\Scheduling\Schedule;
use ModernIndigo\Notify\Console\WatchServersCommand;
use ModernIndigo\Notify\Services\NotifySettings;
use ModernIndigo\Notify\Services\Notifier;
use ModernIndigo\Notify\Services\PowerAlerts;
use ModernIndigo\Notify\Services\ServerWatcher;
use ModernIndigo\Notify\Services\StatusPage;
use ModernIndigo\Notify\Services\WebPush;
use Pterodactyl\Contracts\Servers\SendsServerPower;
use Pterodactyl\Extensions\ExtensionProvider;

/**
 * Notifications for Modern Indigo on Pterodactyl 2: the bell, the alerts of the servers, the phone notifications, the
 * announcements, the maintenances and the public status page.
 */
class NotifyProvider extends ExtensionProvider
{
    public function register(): void
    {
        $this->app->singleton(NotifySettings::class);
        $this->app->singleton(Notifier::class);
        $this->app->singleton(WebPush::class);
        $this->app->singleton(StatusPage::class);
        $this->app->singleton(ServerWatcher::class);
    }

    public function boot(): void
    {
        $this->loadExtensionViews();

        // /api/client/extensions/mi-notify, /api/client/servers/{server}/extensions/mi-notify, /api/admin/extensions/mi-notify
        $this->registerApiRoutes();
        $this->registerRootRoutes($this->extensionPath('routes', 'status.php'), 'status');
        $this->registerRootRoutes($this->extensionPath('routes', 'push.php'), 'push');

        // The power buttons send their alert at once.
        $this->wrapAction(SendsServerPower::class, fn (SendsServerPower $inner): SendsServerPower => new PowerAlerts($inner));

        $this->registerCommands([WatchServersCommand::class]);
        $this->registerSchedule(function (Schedule $schedule): void {
            $schedule->command('mi-notify:watch')->everyMinute()->withoutOverlapping(5);
        });
    }
}
