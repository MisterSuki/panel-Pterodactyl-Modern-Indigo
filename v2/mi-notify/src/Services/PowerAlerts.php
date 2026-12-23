<?php

declare(strict_types=1);

namespace ModernIndigo\Notify\Services;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Pterodactyl\Contracts\Servers\SendsServerPower;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Throwable;

/**
 * Around the power buttons of the panel: the action runs as before, then its alert is sent after the answer, and the
 * watch knows the stop was wanted (not a crash).
 */
final readonly class PowerAlerts implements SendsServerPower
{
    public function __construct(private SendsServerPower $inner) {}

    public function send(Server $server, string $signal): void
    {
        $this->inner->send($server, $signal);

        $user = Auth::user();
        $by = $user instanceof User ? $user->username : null;
        $alert = function () use ($server, $signal, $by): void {
            try {
                app(ServerWatcher::class)->powerAction($server, $signal, $by);
            } catch (Throwable $exception) {
                Log::info('A power alert could not be sent.', ['server' => $server->uuid, 'error' => $exception->getMessage()]);
            }
        };
        app()->runningInConsole() ? $alert() : app()->terminating($alert);
    }
}
