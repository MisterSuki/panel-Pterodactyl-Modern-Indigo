<?php

declare(strict_types=1);

namespace ModernIndigo\Game;

use Illuminate\Console\Scheduling\Schedule;
use ModernIndigo\Game\Console\BackupsCommand;
use ModernIndigo\Game\Console\SampleCommand;
use ModernIndigo\Game\Services\AutoBackups;
use ModernIndigo\Game\Services\FiveMStatus;
use ModernIndigo\Game\Services\PlayerCounter;
use ModernIndigo\Game\Services\Sampler;
use Pterodactyl\Contracts\Backups\DeletesBackups;
use Pterodactyl\Extensions\ExtensionProvider;

/**
 * The games of Modern Indigo on Pterodactyl 2: the players (Steam, Minecraft Java and Bedrock, FiveM), txAdmin, the
 * statistics of the players and the resources, and the automatic backups.
 */
class GameProvider extends ExtensionProvider
{
    public function register(): void
    {
        $this->app->singleton(FiveMStatus::class);
        $this->app->singleton(PlayerCounter::class);
        $this->app->singleton(Sampler::class, fn ($app) => new Sampler($app->make(PlayerCounter::class)));
        $this->app->bind(AutoBackups::class, fn ($app) => new AutoBackups($app->make(DeletesBackups::class)));
    }

    public function boot(): void
    {
        // /api/client/servers/{server}/extensions/mi-game
        $this->registerApiRoutes();

        $this->registerCommands([SampleCommand::class, BackupsCommand::class]);
        $this->registerSchedule(function (Schedule $schedule): void {
            $schedule->command('mi-game:sample')->everyFiveMinutes()->withoutOverlapping(10);
            $schedule->command('mi-game:backups')->everyMinute()->withoutOverlapping(10);
        });
    }
}
