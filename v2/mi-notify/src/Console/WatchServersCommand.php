<?php

declare(strict_types=1);

namespace ModernIndigo\Notify\Console;

use Illuminate\Console\Command;
use ModernIndigo\Notify\Services\ServerWatcher;

class WatchServersCommand extends Command
{
    protected $signature = 'mi-notify:watch {--sample : Also note whether each node answered, for the status page}';

    protected $description = 'Sends the alerts of the servers (crash, start, stop, memory, disk) and watches the nodes for the status page.';

    public function handle(ServerWatcher $watcher): int
    {
        $watcher->run((bool) $this->option('sample') || (int) date('i') % 5 === 0);

        return self::SUCCESS;
    }
}
