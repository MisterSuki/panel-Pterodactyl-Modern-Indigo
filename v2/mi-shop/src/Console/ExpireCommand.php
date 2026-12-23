<?php

declare(strict_types=1);

namespace ModernIndigo\Shop\Console;

use Illuminate\Console\Command;
use ModernIndigo\Shop\Services\ShopService;

class ExpireCommand extends Command
{
    protected $signature = 'mi-shop:expire';

    protected $description = 'Suspends the shop servers whose paid time has ended (nothing is deleted).';

    public function handle(ShopService $shop): int
    {
        $this->info(sprintf('%d server(s) suspended.', $shop->expireDue()));

        return self::SUCCESS;
    }
}
