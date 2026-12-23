<?php

declare(strict_types=1);

namespace ModernIndigo\Admin\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * The quick search of the administration, as on 1.x (Ctrl+K): servers by name, identifier, owner, address (IP, IP:port
 * or port) or domain; people by name or email; nodes by name or address.
 */
class SearchController
{
    private const int PER_GROUP = 6;

    public function __invoke(Request $request): JsonResponse
    {
        $query = mb_substr(trim((string) $request->query('q')), 0, 100);
        if (mb_strlen($query) < 2) {
            return new JsonResponse(['groups' => []]);
        }
        $like = '%'.addcslashes(mb_strtolower($query), '%_\\').'%';

        $found = [
            'servers' => $this->servers($query, $like),
            'users' => User::query()
                ->where(fn (Builder $q) => $q->whereRaw('LOWER(username) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(email) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(name_first) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(name_last) LIKE ?', [$like]))
                ->orderBy('username')->limit(self::PER_GROUP)->get()
                ->map(fn (User $user): array => [
                    'id' => $user->id,
                    'title' => $user->username,
                    'subtitle' => $user->email,
                    'badge' => $user->root_admin ? 'admin' : null,
                ])->values()->all(),
            'nodes' => Node::query()
                ->where(fn (Builder $q) => $q->whereRaw('LOWER(name) LIKE ?', [$like])->orWhereRaw('LOWER(fqdn) LIKE ?', [$like]))
                ->orderBy('name')->limit(self::PER_GROUP)->get()
                ->map(fn (Node $node): array => ['id' => $node->id, 'title' => $node->name, 'subtitle' => $node->fqdn, 'badge' => null])
                ->values()->all(),
        ];

        $groups = [];
        foreach ($found as $kind => $items) {
            if ($items !== []) {
                $groups[] = ['kind' => $kind, 'items' => $items];
            }
        }

        return new JsonResponse(['groups' => $groups]);
    }

    /** @return list<array{id: int, title: string, subtitle: string, badge: ?string}> */
    private function servers(string $query, string $like): array
    {
        $ids = Server::query()->withoutGlobalScopes()
            ->leftJoin('users', 'users.id', '=', 'servers.owner_id')
            ->where(fn (Builder $q) => $q->whereRaw('LOWER(servers.name) LIKE ?', [$like])
                ->orWhere('servers.uuidShort', $query)
                ->orWhere('servers.uuid', 'LIKE', addcslashes($query, '%_\\').'%')
                ->orWhereRaw('LOWER(users.username) LIKE ?', [$like])
                ->orWhereRaw('LOWER(users.email) LIKE ?', [$like]))
            ->limit(self::PER_GROUP)->pluck('servers.id')->all();

        // An address of the server: an IP, IP:port or a port.
        if (preg_match('/^(?:(\d{1,3}(?:\.\d{1,3}){3}))?:?(\d{1,5})?$/', $query, $m) === 1 && (($m[1] ?? '') !== '' || ($m[2] ?? '') !== '')) {
            $ids = array_merge($ids, Allocation::query()->whereNotNull('server_id')
                ->when(($m[1] ?? '') !== '', fn ($q) => $q->where(fn ($w) => $w->where('ip', $m[1])->orWhere('ip_alias', $m[1])))
                ->when(($m[2] ?? '') !== '', fn ($q) => $q->where('port', (int) $m[2]))
                ->limit(self::PER_GROUP)->pluck('server_id')->all());
        }

        // Its domains (the Website and Domains tabs of mi-web), when that extension is there.
        $first = explode('.', mb_strtolower($query))[0];
        foreach (['server_web_domains' => ['hostname', $like, 'LIKE'], 'server_custom_domains' => ['hostname', $like, 'LIKE'], 'server_subdomains' => ['name', $first, '=']] as $table => [$column, $value, $operator]) {
            if (Schema::hasTable($table)) {
                $ids = array_merge($ids, DB::table($table)->whereRaw("LOWER({$column}) {$operator} ?", [$value])->limit(self::PER_GROUP)->pluck('server_id')->all());
            }
        }

        return Server::query()->withoutGlobalScopes()->with(['user', 'node', 'allocation'])->whereIn('id', array_unique(array_map('intval', $ids)))
            ->limit(self::PER_GROUP)->get()
            ->map(fn (Server $server): array => [
                'id' => $server->id,
                'title' => $server->name,
                'subtitle' => implode(' · ', array_filter([
                    $server->user?->username,
                    $server->node?->name,
                    $server->allocation ? $server->allocation->alias.':'.$server->allocation->port : null,
                ])),
                'badge' => $server->isSuspended() ? 'suspended' : null,
            ])->values()->all();
    }
}
