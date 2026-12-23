<?php

declare(strict_types=1);

namespace ModernIndigo\Shop\Console;

use Illuminate\Console\Command;
use ModernIndigo\Shop\Services\ResourceBillingService;

class InvoiceCommand extends Command
{
    protected $signature = 'mi-shop:invoice {--suspend : Also suspend the servers of invoices past their due date}';

    protected $description = 'Makes the monthly invoices of the extra resources (on the first of the month) and suspends the unpaid ones.';

    public function handle(ResourceBillingService $billing): int
    {
        // Run every hour: invoices are only made on the first of the month, and never twice for the same month.
        if (now()->day === 1) {
            $this->info(sprintf('%d invoice(s) made.', $billing->buildInvoices()));
        }
        if ($this->option('suspend')) {
            $this->info(sprintf('%d server(s) suspended for an unpaid invoice.', $billing->suspendOverdue()));
        }

        return self::SUCCESS;
    }
}
