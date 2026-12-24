<?php

declare(strict_types=1);

namespace ModernIndigo\Install\Console;

use Illuminate\Console\Command;
use ModernIndigo\Install\Services\WingsInstaller;

/** Installs Wings on the machine of a node (started by the "Install Wings" tab of the node). */
class InstallWingsCommand extends Command
{
    protected $signature = 'mi-install:wings {node : The id of the node}';

    protected $description = 'Installs Wings on the machine of a node over SSH (started from the administration).';

    public function handle(WingsInstaller $installer): int
    {
        return $installer->forNode((int) $this->argument('node'))->run() ? self::SUCCESS : self::FAILURE;
    }
}
