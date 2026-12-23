<?php

declare(strict_types=1);

namespace ModernIndigo\Game\Services;

use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Daemon\DaemonConnection;
use Throwable;

/**
 * Every five minutes, writes what each running server uses (processor, memory, disk) and how many players are on it,
 * for the statistics. Kept 31 days, as on 1.x.
 */
class Sampler
{
    public const int KEEP_DAYS = 31;

    /** @param  (Closure(Node): array<string, array{state: string, cpu: float, memory: int, disk: int}>)|null  $states  for the tests */
    public function __construct(private readonly PlayerCounter $players, private readonly ?Closure $states = null) {}

    /** @return array{servers: int, players: int} */
    public function run(): array
    {
        $written = ['servers' => 0, 'players' => 0];
        foreach (Node::query()->get() as $node) {
            /** @var Node $node */
            if ($node->isUnderMaintenance()) {
                continue;
            }
            try {
                $states = $this->states !== null ? ($this->states)($node) : $this->wings($node);
            } catch (Throwable) {
                continue;
            }

            $usage = [];
            foreach (Server::query()->with(['allocation', 'allocations', 'node', 'egg'])->where('node_id', $node->id)->whereNull('status')->get() as $server) {
                /** @var Server $server */
                $state = $states[$server->uuid] ?? null;
                if ($state === null || $state['state'] !== 'running') {
                    continue;
                }
                $usage[] = [
                    'server_id' => $server->id,
                    'cpu' => (int) round(max(0.0, $state['cpu']) * 10),
                    'memory' => intdiv(max(0, $state['memory']), 1048576),
                    'disk' => intdiv(max(0, $state['disk']), 1048576),
                    'created_at' => now(),
                ];
                try {
                    $count = $this->players->count($server);
                    if ($count !== null && $this->players->record($server, $count)) {
                        $written['players']++;
                    }
                } catch (Throwable $exception) {
                    Log::info('The players of a server could not be counted.', ['server' => $server->uuid, 'error' => $exception->getMessage()]);
                }
            }
            foreach (array_chunk($usage, 500) as $chunk) {
                DB::table('server_resource_samples')->insert($chunk);
            }
            $written['servers'] += count($usage);
        }

        if ((int) date('G') === 3 && (int) date('i') < 5) {
            $this->prune();
        }

        return $written;
    }

    public function prune(): void
    {
        DB::table('server_player_samples')->where('created_at', '<', now()->subDays(self::KEEP_DAYS))->delete();
        DB::table('server_resource_samples')->where('created_at', '<', now()->subDays(self::KEEP_DAYS))->delete();
    }

    /** @return array<string, array{state: string, cpu: float, memory: int, disk: int}> */
    private function wings(Node $node): array
    {
        $response = DaemonConnection::forNode($node)->request('GET', '/api/servers', ['timeout' => 5, 'connect_timeout' => 3]);
        $out = [];
        foreach ((array) json_decode($response->body(), true) as $item) {
            if (! is_array($item)) {
                continue;
            }
            $uuid = $item['configuration']['uuid'] ?? $item['uuid'] ?? null;
            if (! is_string($uuid)) {
                continue;
            }
            $use = (array) ($item['utilization'] ?? []);
            $out[$uuid] = [
                'state' => (string) ($item['state'] ?? $use['state'] ?? 'offline'),
                'cpu' => (float) ($use['cpu_absolute'] ?? 0),
                'memory' => (int) ($use['memory_bytes'] ?? 0),
                'disk' => (int) ($use['disk_bytes'] ?? 0),
            ];
        }

        return $out;
    }
}
