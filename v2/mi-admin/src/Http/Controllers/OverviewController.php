<?php

declare(strict_types=1);

namespace ModernIndigo\Admin\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/** The figures of the overview of 1.x: counts, how full each node is, the latest servers and users. */
class OverviewController
{
    private const int NODES = 12;

    private const int LATEST = 6;

    public function show(): JsonResponse
    {
        $servers = Server::query()->toBase()
            ->selectRaw("count(*) as total, sum(case when status = 'suspended' then 1 else 0 end) as suspended, sum(case when status in ('install_failed', 'reinstall_failed') then 1 else 0 end) as attention")
            ->first();
        $users = User::query()->toBase()->selectRaw('count(*) as total, sum(case when root_admin = 1 then 1 else 0 end) as admins')->first();

        return new JsonResponse([
            'counts' => [
                'servers' => ['total' => (int) ($servers->total ?? 0), 'suspended' => (int) ($servers->suspended ?? 0), 'attention' => (int) ($servers->attention ?? 0)],
                'users' => ['total' => (int) ($users->total ?? 0), 'admins' => (int) ($users->admins ?? 0)],
                'nodes' => ['total' => Node::query()->count(), 'maintenance' => Node::query()->where('maintenance_mode', true)->count()],
            ],
            'nodes' => $this->nodes(),
            'servers' => Server::query()->without('allocation')->with(['user:id,username', 'node:id,name'])->latest()->limit(self::LATEST)->get()
                ->map(fn (Server $server): array => [
                    'id' => $server->id,
                    'name' => $server->name,
                    'owner' => $server->user?->username,
                    'node' => $server->node?->name,
                    'status' => $server->status,
                    'created_at' => $server->created_at?->toIso8601String(),
                ])->all(),
            'users' => User::query()->latest()->limit(self::LATEST)->get()
                ->map(fn (User $user): array => [
                    'id' => $user->id,
                    'username' => $user->username,
                    'admin' => (bool) $user->root_admin,
                    'created_at' => $user->created_at?->toIso8601String(),
                ])->all(),
        ]);
    }

    /**
     * How much of each node is promised to servers, taking its over-allocation into account. A node that allows
     * unlimited over-allocation has no ceiling to measure against, and gets no percentage.
     *
     * @return list<array<string, mixed>>
     */
    private function nodes(): array
    {
        return Node::query()
            ->withCount('servers')
            ->withSum('servers as allocated_memory', 'memory')
            ->withSum('servers as allocated_disk', 'disk')
            ->orderBy('name')
            ->limit(self::NODES)
            ->get()
            ->map(fn (Node $node): array => [
                'id' => $node->id,
                'name' => $node->name,
                'maintenance' => (bool) $node->maintenance_mode,
                'servers' => (int) $node->getAttribute('servers_count'),
                'memory' => self::usage((int) $node->getAttribute('allocated_memory'), (int) $node->memory, (int) $node->memory_overallocate),
                'disk' => self::usage((int) $node->getAttribute('allocated_disk'), (int) $node->disk, (int) $node->disk_overallocate),
            ])
            ->values()
            ->all();
    }

    /** @return array{allocated: int, total: int, percent: int|null} */
    public static function usage(int $allocated, int $total, int $overallocate): array
    {
        $ceiling = $overallocate < 0 ? 0 : (int) floor($total * (1 + $overallocate / 100));

        return ['allocated' => $allocated, 'total' => $total, 'percent' => $ceiling > 0 ? (int) round($allocated / $ceiling * 100) : null];
    }
}
