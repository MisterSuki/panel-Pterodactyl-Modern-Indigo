<?php

declare(strict_types=1);

namespace ModernIndigo\Game\Console;

use Illuminate\Console\Command;
use ModernIndigo\Game\Services\AutoBackups;

class BackupsCommand extends Command
{
    protected $signature = 'mi-game:backups';

    protected $description = 'Makes the automatic backups that are due, and removes the old ones.';

    public function handle(AutoBackups $backups): int
    {
        $done = $backups->runDue();
        if ($done['started'] || $done['failed']) {
            $this->line(sprintf('%d backup(s) started, %d failed.', $done['started'], $done['failed']));
        }

        return self::SUCCESS;
    }
}
