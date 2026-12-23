<?php

declare(strict_types=1);

namespace ModernIndigo\Account\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * Where each person is on the panel ("Actifs maintenant" of the administration): the page they have open, told by
 * their browser every half minute, and the server when it is one of theirs.
 */
class Presence
{
    /** A person seen less than this many seconds ago is on the panel. */
    public const int ACTIVE_SECONDS = 90;

    /** The tabs of a server that are told apart. Any other one is just "server". */
    private const array SERVER_TABS = ['files', 'databases', 'schedules', 'users', 'backups', 'network', 'startup', 'settings', 'activity', 'alerts', 'web'];

    /**
     * @return array{page: string, server: string|null}
     */
    public function resolve(string $path): array
    {
        $segments = array_values(array_filter(explode('/', trim($path)), fn (string $segment) => $segment !== ''));
        $first = $segments[0] ?? '';

        if ($first === '') {
            return ['page' => 'dashboard', 'server' => null];
        }
        if ($first === 'account') {
            return ['page' => in_array($segments[1] ?? '', ['support', 'shop', 'files', 'vps'], true) ? (string) $segments[1] : 'account', 'server' => null];
        }
        if ($first === 'server' && isset($segments[1]) && preg_match('/^[A-Za-z0-9-]{1,36}$/', $segments[1]) === 1) {
            $tab = $segments[2] ?? '';
            if ($tab === 'extensions') {
                $tab = $segments[4] ?? $segments[3] ?? '';
            }

            return [
                'page' => $tab === '' ? 'console' : (in_array($tab, self::SERVER_TABS, true) ? $tab : 'server'),
                'server' => $segments[1],
            ];
        }
        if ($first === 'panel' || $first === 'admin') {
            return ['page' => 'admin', 'server' => null];
        }

        return ['page' => 'panel', 'server' => null];
    }

    /** Keeps where the person is. Written at most every 20 seconds for the same page. */
    public function record(User $user, string $path): void
    {
        $where = $this->resolve((string) parse_url($path, PHP_URL_PATH));
        $key = 'mi-account:presence:'.$user->id;
        if (Cache::get($key) === $where) {
            return;
        }

        // The server is only kept if the person can open it: the list of the administration never names a server
        // that was not theirs to begin with.
        $serverId = null;
        if ($where['server'] !== null) {
            $query = $user->root_admin ? Server::query()->without('allocation') : $user->accessibleServers()->without('allocation');
            $id = $query->where(fn ($q) => $q->where('servers.uuidShort', $where['server'])->orWhere('servers.uuid', $where['server']))->value('servers.id');
            $serverId = $id === null ? null : (int) $id;
        }

        DB::table('mi_presence')->updateOrInsert(['user_id' => $user->id], ['seen_at' => now(), 'page' => $where['page'], 'server_id' => $serverId]);
        Cache::put($key, $where, 20);
    }

    /**
     * The people on the panel right now, the last seen first.
     *
     * @return array<int, array{id: int, username: string, email: string, admin: bool, avatar: string|null, page: string|null, server: string|null, server_uuid: string|null, seconds: int}>
     */
    public function online(int $limit = 30): array
    {
        $now = now();
        $rows = DB::table('mi_presence')
            ->join('users', 'users.id', '=', 'mi_presence.user_id')
            ->leftJoin('servers', 'servers.id', '=', 'mi_presence.server_id')
            ->where('mi_presence.seen_at', '>=', $now->copy()->subSeconds(self::ACTIVE_SECONDS))
            ->orderByDesc('mi_presence.seen_at')
            ->limit($limit)
            ->get(['users.id', 'users.username', 'users.email', 'users.root_admin', 'mi_presence.seen_at', 'mi_presence.page', 'servers.name as server', 'servers.uuidShort as server_uuid']);

        $avatars = User::query()->whereIn('id', $rows->pluck('id')->all())->get()->mapWithKeys(fn (User $user) => [$user->id => $user->avatar_url]);
        $list = [];
        foreach ($rows as $row) {
            $list[] = [
                'id' => (int) $row->id,
                'username' => (string) $row->username,
                'email' => (string) $row->email,
                'admin' => (bool) $row->root_admin,
                'avatar' => $avatars[(int) $row->id] ?? null,
                'page' => $row->page === null ? null : (string) $row->page,
                'server' => $row->server === null ? null : (string) $row->server,
                'server_uuid' => $row->server_uuid === null ? null : (string) $row->server_uuid,
                'seconds' => max(0, $now->getTimestamp() - (int) strtotime((string) $row->seen_at)),
            ];
        }

        return $list;
    }

    /**
     * Where one person is, for the page of the user in the administration.
     *
     * @return array{online: bool, page: string|null, server: string|null, server_uuid: string|null, seconds: int|null}
     */
    public function of(User $user): array
    {
        $row = DB::table('mi_presence')->leftJoin('servers', 'servers.id', '=', 'mi_presence.server_id')
            ->where('mi_presence.user_id', $user->id)->first(['mi_presence.seen_at', 'mi_presence.page', 'servers.name as server', 'servers.uuidShort as server_uuid']);
        if ($row === null) {
            return ['online' => false, 'page' => null, 'server' => null, 'server_uuid' => null, 'seconds' => null];
        }
        $seconds = max(0, now()->getTimestamp() - (int) strtotime((string) $row->seen_at));
        $online = $seconds <= self::ACTIVE_SECONDS;

        return [
            'online' => $online,
            'page' => $online && $row->page !== null ? (string) $row->page : null,
            'server' => $online && $row->server !== null ? (string) $row->server : null,
            'server_uuid' => $online && $row->server_uuid !== null ? (string) $row->server_uuid : null,
            'seconds' => $seconds,
        ];
    }
}
