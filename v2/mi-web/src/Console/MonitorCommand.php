<?php

declare(strict_types=1);

namespace ModernIndigo\Web\Console;

use Illuminate\Console\Command;
use ModernIndigo\Web\Services\WebsiteMonitorService;

/** Visits every running website once, and warns the owners of those that stopped answering. */
class MonitorCommand extends Command
{
    protected $signature = 'mi-web:monitor';

    protected $description = 'Check that the websites answer, and warn their owners when they do not.';

    public function handle(WebsiteMonitorService $monitor): int
    {
        $this->info($monitor->run().' website(s) checked.');

        return self::SUCCESS;
    }
}
