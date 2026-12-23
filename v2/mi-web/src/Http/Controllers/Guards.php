<?php

declare(strict_types=1);

namespace ModernIndigo\Web\Http\Controllers;

use Illuminate\Http\Request;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use ModernIndigo\Web\Services\Fail;
use Pterodactyl\Exceptions\DisplayException;

/** What the pages of a server check: the right of the person on the server, and the ports that are its own. */
trait Guards
{
    /** Every permission must be held: the panel only lets a subuser see the server, the page checks the rest. */
    protected function allow(Request $request, Server $server, string ...$permissions): void
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        foreach ($permissions as $permission) {
            abort_unless($user->can($permission, $server), 403);
        }
    }

    /** @throws DisplayException */
    protected function allocation(Server $server, mixed $id): ?Allocation
    {
        if ($id === null || $id === '' || (int) $id === 0) {
            return null;
        }
        $allocation = Allocation::query()->with('node')->where('server_id', $server->id)->find((int) $id);
        if (! $allocation instanceof Allocation) {
            throw Fail::with('allocation');
        }

        return $allocation;
    }
}
