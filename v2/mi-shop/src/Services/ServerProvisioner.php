<?php

declare(strict_types=1);

namespace ModernIndigo\Shop\Services;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use ModernIndigo\Shop\Models\Offer;
use Pterodactyl\Contracts\Servers\CreatesServers;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Objects\DeploymentObject;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Throwable;

/**
 * Makes the server of an offer for the person who bought it, through the panel's own server creation: the node and the
 * port are chosen by the panel, among the nodes of the location that still have room and accept the game.
 */
class ServerProvisioner
{
    public function __construct(private readonly CreatesServers $creation) {}

    /** @throws Throwable when the server cannot be made (no room, no free port, the node does not answer...) */
    public function provision(User $user, Offer $offer): Server
    {
        $egg = Egg::query()->with('variables')->findOrFail($offer->egg_id);

        return $this->make($user, $egg, [
            'memory' => $offer->memory,
            'disk' => $offer->disk,
            'cpu' => $offer->cpu,
            'database_limit' => $offer->database_limit,
            'allocation_limit' => $offer->allocation_limit,
            'backup_limit' => $offer->backup_limit,
        ], $offer->name, 'Bought in the shop', [$offer->location_id], $offer->environment ?? []);
    }

    /**
     * Makes a server a client built themselves: an egg and the resources they chose, placed among the locations given
     * (or every location when none is given).
     *
     * @param  array{memory: int, disk: int, cpu: int, database_limit: int, allocation_limit: int, backup_limit: int}  $limits
     * @param  list<int>  $locationIds
     * @param  array<string, string>  $variables
     *
     * @throws Throwable
     */
    public function provisionCustom(User $user, int $eggId, array $limits, string $name, array $locationIds, array $variables = []): Server
    {
        $egg = Egg::query()->with('variables')->findOrFail($eggId);

        return $this->make($user, $egg, $limits, $name, 'Custom server', $locationIds, $variables);
    }

    /**
     * @param  array{memory: int, disk: int, cpu: int, database_limit: int, allocation_limit: int, backup_limit: int}  $limits
     * @param  list<int>  $locationIds
     * @param  array<string, string>  $variables
     */
    private function make(User $user, Egg $egg, array $limits, string $name, string $description, array $locationIds, array $variables): Server
    {
        // Every variable of the egg gets its default value; the offer or the client sets some of them.
        $environment = [];
        foreach ($egg->variables as $variable) {
            $environment[$variable->env_variable] = (string) $variable->default_value;
        }
        foreach ($variables as $key => $value) {
            if (array_key_exists($key, $environment)) {
                $environment[$key] = (string) $value;
            }
        }

        $server = $this->creation->create([
            'name' => Str::limit($name.' - '.$user->username, 60, ''),
            'description' => $description,
            'owner_id' => $user->id,
            'egg_id' => $egg->id,
            'memory' => $limits['memory'],
            'swap' => 0,
            'disk' => $limits['disk'],
            'io' => 500,
            'cpu' => $limits['cpu'],
            'threads' => null,
            'oom_disabled' => true,
            'database_limit' => $limits['database_limit'],
            'allocation_limit' => $limits['allocation_limit'],
            'backup_limit' => $limits['backup_limit'],
            'startup' => $egg->startup,
            'image' => (string) Arr::first($egg->docker_images ?? []),
            'environment' => $environment,
            'skip_scripts' => false,
            'start_on_completion' => true,
        ], (new DeploymentObject)->setLocations($locationIds)->setDedicated(false)->setPorts([]));

        $this->addTxAdminPort($server, $egg);

        return $server;
    }

    /**
     * A FiveM server needs a second port for txAdmin: a free port on the same node is given on top of the game port,
     * without counting against the extra ports the client paid for. If none is free the server is still made.
     */
    private function addTxAdminPort(Server $server, Egg $egg): void
    {
        if (mb_stripos($egg->name, 'fivem') === false) {
            return;
        }

        try {
            $extra = Allocation::query()
                ->where('node_id', $server->node_id)
                ->whereNull('server_id')
                ->where('id', '!=', $server->allocation_id)
                ->first();

            if (! $extra instanceof Allocation) {
                Log::warning('No free port for txAdmin on the node of a new FiveM server.', ['server' => $server->id]);

                return;
            }

            $extra->update(['server_id' => $server->id]);
            Server::query()->whereKey($server->id)->update(['allocation_limit' => (int) $server->allocation_limit + 1]);
        } catch (Throwable $exception) {
            Log::warning('The txAdmin port could not be assigned.', ['server' => $server->id, 'error' => $exception->getMessage()]);
        }
    }
}
