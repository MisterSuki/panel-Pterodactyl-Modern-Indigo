<?php

declare(strict_types=1);

namespace ModernIndigo\Admin\Http\Controllers;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Pterodactyl\Contracts\Servers\SendsServerPower;
use Pterodactyl\Contracts\Servers\TogglesServerSuspension;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Daemon\DaemonConnection;
use Throwable;

/**
 * The servers of the administration, live, as on 1.x: their state and use (one request to Wings per node, kept a few
 * seconds), and the power and suspension of several servers at once.
 */
class LiveServersController
{
    private const int MAX_SERVERS = 500;

    private const int STATES_SECONDS = 3;

    public function __construct(private readonly Cache $cache, private readonly SendsServerPower $power, private readonly TogglesServerSuspension $suspension) {}

    public function index(): JsonResponse
    {
        $servers = Server::query()->with(['node', 'user'])->orderBy('name')->limit(self::MAX_SERVERS)->get();

        $out = [];
        foreach ($servers->groupBy('node_id') as $group) {
            $first = $group->first();
            $states = $first instanceof Server && $first->node instanceof Node ? $this->statesOf($first->node) : null;
            foreach ($group as $server) {
                if (! $server instanceof Server) {
                    continue;
                }
                $out[] = [
                    'id' => (int) $server->id,
                    'uuid' => (string) $server->uuid,
                    'name' => (string) $server->name,
                    'owner' => $server->user?->username,
                    'node' => $server->node?->name,
                ] + $this->describe($server, $states);
            }
        }
        usort($out, fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));

        return new JsonResponse(['servers' => $out]);
    }

    public function power(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:'.self::MAX_SERVERS],
            'ids.*' => ['integer'],
            'signal' => ['required', 'string', 'in:start,stop,restart,kill'],
        ]);

        $done = 0;
        $errors = [];
        foreach ($this->servers($data['ids']) as $server) {
            if ($server->status !== null) {
                $errors[] = $server->name.': '.($server->isSuspended() ? 'suspended' : 'not installed');

                continue;
            }
            try {
                $this->power->send($server, $data['signal']);
            } catch (Throwable) {
                $errors[] = $server->name.': the node did not answer';

                continue;
            }
            $this->log('server:power.'.$data['signal'], $server);
            $done++;
        }
        $this->forgetStates();

        return new JsonResponse(['done' => $done, 'errors' => $errors]);
    }

    public function suspension(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:'.self::MAX_SERVERS],
            'ids.*' => ['integer'],
            'action' => ['required', 'string', 'in:suspend,unsuspend'],
        ]);

        $done = 0;
        $errors = [];
        foreach ($this->servers($data['ids']) as $server) {
            $suspend = $data['action'] === 'suspend';
            if ($suspend === $server->isSuspended()) {
                continue;
            }
            try {
                $this->suspension->toggle($server, $suspend ? TogglesServerSuspension::ACTION_SUSPEND : TogglesServerSuspension::ACTION_UNSUSPEND);
                $done++;
            } catch (Throwable $exception) {
                $errors[] = $server->name.': '.$exception->getMessage();
            }
        }
        $this->forgetStates();

        return new JsonResponse(['done' => $done, 'errors' => $errors]);
    }

    /**
     * @param  array<int, int|string>  $ids
     * @return Collection<int, Server>
     */
    private function servers(array $ids): Collection
    {
        return Server::query()->with('node')->whereIn('id', array_map('intval', $ids))->get();
    }

    /**
     * The state of every server of a node by uuid, or null when the node does not answer.
     *
     * @return array<string, array{state: string, cpu: float, memory: int, memory_limit: int, uptime: int}>|null
     */
    private function statesOf(Node $node): ?array
    {
        /** @var array{ok: bool, states: array<string, array{state: string, cpu: float, memory: int, memory_limit: int, uptime: int}>} $states */
        $states = $this->cache->remember('mi-admin:live:'.$node->id, self::STATES_SECONDS, fn (): array => $this->fetch($node));

        return $states['ok'] ? $states['states'] : null;
    }

    /** @return array{ok: bool, states: array<string, array{state: string, cpu: float, memory: int, memory_limit: int, uptime: int}>} */
    protected function fetch(Node $node): array
    {
        try {
            $list = json_decode(DaemonConnection::forNode($node)->request('GET', '/api/servers', ['timeout' => 5])->body(), true);
        } catch (Throwable) {
            return ['ok' => false, 'states' => []];
        }

        $states = [];
        foreach (is_array($list) ? $list : [] as $item) {
            if (! is_array($item)) {
                continue;
            }
            $uuid = $item['configuration']['uuid'] ?? $item['uuid'] ?? null;
            if (! is_string($uuid)) {
                continue;
            }
            $use = is_array($item['utilization'] ?? null) ? $item['utilization'] : [];
            $states[$uuid] = [
                'state' => (string) ($item['state'] ?? $use['state'] ?? 'offline'),
                'cpu' => (float) ($use['cpu_absolute'] ?? 0),
                'memory' => (int) ($use['memory_bytes'] ?? 0),
                'memory_limit' => (int) ($use['memory_limit_bytes'] ?? 0),
                'uptime' => (int) ($use['uptime'] ?? 0),
            ];
        }

        return ['ok' => true, 'states' => $states];
    }

    private function forgetStates(): void
    {
        foreach (Node::query()->pluck('id') as $id) {
            $this->cache->forget('mi-admin:live:'.$id);
        }
    }

    /**
     * @param  array<string, array{state: string, cpu: float, memory: int, memory_limit: int, uptime: int}>|null  $states
     * @return array<string, mixed>
     */
    private function describe(Server $server, ?array $states): array
    {
        if ($server->isSuspended()) {
            return ['state' => 'suspended'];
        }
        if (! $server->isInstalled()) {
            return ['state' => 'installing'];
        }
        if ($states === null) {
            return ['state' => 'unreachable'];
        }
        $live = $states[(string) $server->uuid] ?? null;
        if ($live === null) {
            return ['state' => 'unknown'];
        }
        $memoryLimit = (int) $server->memory > 0 ? (int) $server->memory * 1048576 : $live['memory_limit'];

        return [
            'state' => $live['state'],
            'cpu' => round($live['cpu'], 1),
            'cpu_limit' => (int) $server->cpu,
            'memory' => $live['memory'],
            'memory_limit' => $memoryLimit,
            'uptime' => $live['uptime'],
        ];
    }

    private function log(string $event, Server $server): void
    {
        try {
            Activity::event($event)->subject($server)->log();
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
