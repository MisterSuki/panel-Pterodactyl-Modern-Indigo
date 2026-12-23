<?php

declare(strict_types=1);

namespace ModernIndigo\Vps\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use ModernIndigo\Vps\Models\Vm;
use ModernIndigo\Vps\Services\ProxmoxProvisioner;

/** One step of the creation or the deletion of a VPS; it comes back a few seconds later while there is more to do. */
class VmJob implements ShouldQueue
{
    use Queueable;

    // The provisioner retries the steps itself; a job that failed is not run again by the worker.
    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public int $vmId) {}

    public function handle(ProxmoxProvisioner $provisioner): void
    {
        $vm = Vm::query()->with(['host', 'ip'])->find($this->vmId);
        if (! $vm instanceof Vm) {
            return;
        }

        if ($provisioner->step($vm)) {
            self::dispatch($this->vmId)->delay(now()->addSeconds(5));
        }
    }
}
