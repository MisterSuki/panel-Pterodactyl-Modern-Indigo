<?php

declare(strict_types=1);

namespace ModernIndigo\Install\Console;

use Illuminate\Console\Command;
use ModernIndigo\Install\Services\DatabaseHostInstaller;

/** Makes a database host over SSH (started from the Database Hosts page). */
class InstallDatabaseHostCommand extends Command
{
    protected $signature = 'mi-install:database-host';

    protected $description = 'Makes a database host (MariaDB) over SSH (started from the administration).';

    public function handle(DatabaseHostInstaller $installer): int
    {
        return $installer->run() ? self::SUCCESS : self::FAILURE;
    }
}
