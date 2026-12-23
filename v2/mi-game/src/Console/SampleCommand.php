<?php

declare(strict_types=1);

namespace ModernIndigo\Game\Console;

use Illuminate\Console\Command;
use ModernIndigo\Game\Services\Sampler;

class SampleCommand extends Command
{
    protected $signature = 'mi-game:sample';

    protected $description = 'Writes the players and the resources of the running servers, for their statistics.';

    public function handle(Sampler $sampler): int
    {
        $written = $sampler->run();
        $this->line(sprintf('%d server(s), %d player count(s) written.', $written['servers'], $written['players']));

        return self::SUCCESS;
    }
}
