<?php

declare(strict_types=1);

namespace ModernIndigo\Shop\Services;

use Illuminate\Support\Facades\Log;
use ModernIndigo\Shop\Models\Suspension;
use Pterodactyl\Contracts\Servers\TogglesServerSuspension;
use Pterodactyl\Models\Server;
use Throwable;

/**
 * Suspends the servers of the shop and gives them back. The panel's own suspension has no reason, so the shop writes down
 * why it suspended a server: a server an administrator suspended for something else is never given back by the shop.
 * Nothing is ever deleted, so the files of a person who comes back to pay are still there.
 */
class Suspensions
{
    public function __construct(private readonly TogglesServerSuspension $toggle) {}

    /** @return bool whether the server was suspended now */
    public function suspend(?int $serverId, string $reason): bool
    {
        $server = $serverId === null ? null : Server::query()->find($serverId);
        if (! $server instanceof Server) {
            return false;
        }

        try {
            if ($server->isSuspended()) {
                return false;
            }
            $this->toggle->toggle($server, TogglesServerSuspension::ACTION_SUSPEND);
            Suspension::query()->updateOrCreate(['server_id' => $server->id], ['reason' => $reason]);

            return true;
        } catch (Throwable $exception) {
            Log::warning('The shop could not suspend a server.', ['server' => $server->id, 'error' => $exception->getMessage()]);

            return false;
        }
    }

    /**
     * Gives a server back. With reasons, only when the shop suspended it for one of them; without, whatever the reason
     * (an administrator asked for it).
     *
     * @param  list<string>|null  $reasons
     */
    public function lift(?int $serverId, ?array $reasons = null): void
    {
        $server = $serverId === null ? null : Server::query()->find($serverId);
        if (! $server instanceof Server) {
            return;
        }

        try {
            if (! $server->isSuspended()) {
                Suspension::query()->whereKey($server->id)->delete();

                return;
            }
            $reason = Suspension::query()->whereKey($server->id)->value('reason');
            if ($reasons !== null && ! in_array($reason, $reasons, true)) {
                return;
            }
            $this->toggle->toggle($server, TogglesServerSuspension::ACTION_UNSUSPEND);
            Suspension::query()->whereKey($server->id)->delete();
        } catch (Throwable $exception) {
            Log::warning('The shop could not give a server back.', ['server' => $server->id, 'error' => $exception->getMessage()]);
        }
    }
}
