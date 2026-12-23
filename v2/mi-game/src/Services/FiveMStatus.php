<?php

namespace ModernIndigo\Game\Services;

use Pterodactyl\Models\Server;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\Pool;
use Illuminate\Contracts\Cache\Repository as CacheRepository;

/**
 * What the Console page shows for a FiveM server: how many players are connected, and where txAdmin is.
 *
 * A FiveM server answers on its own game port with /players.json and /info.json, so the panel asks the
 * server directly (a browser could not: the panel is served over https and the server over plain http).
 * Only the default allocation of the server itself is ever contacted.
 */
class FiveMStatus
{
    private const PLAYERS_CACHE_SECONDS = 2;

    private const MAX_CACHE_SECONDS = 60;

    private const DEFAULT_TXADMIN_PORT = 40120;

    public function __construct(private CacheRepository $cache)
    {
    }

    /**
     * Loads what the status needs from the server.
     *
     * The variables are read with their own query on purpose, and not with loadMissing(): eager loading builds
     * the relation on an empty model, so the join that picks up the values set for THIS server does not know the
     * server id, and every variable would silently show the egg's default (TXADMIN_ENABLE would always read 0).
     */
    public function prepare(Server $server): Server
    {
        $server->loadMissing(['egg', 'allocation', 'allocations']);
        $server->setRelation('variables', $server->variables()->get());

        return $server;
    }

    /**
     * Whether this is a FiveM (Cfx.re) server, judged from its egg and its startup command.
     */
    public function isFiveM(Server $server): bool
    {
        $egg = $server->egg;
        $text = strtolower(($egg->name ?? '') . ' ' . ($server->startup ?? '') . ' ' . ($egg->startup ?? ''));

        return preg_match('/fivem|cfx|fxserver|citizen_dir/', $text) === 1;
    }

    /**
     * @return array{is_fivem: bool, online: bool, players: int|null, max_players: int|null, txadmin: array{enabled: bool, url: string|null, port: int|null, port_allocated: bool}}
     */
    public function status(Server $server): array
    {
        if (!$this->isFiveM($server)) {
            return ['is_fivem' => false, 'online' => false, 'players' => null, 'max_players' => null, 'txadmin' => $this->txadmin($server)];
        }

        $allocation = $server->allocation;
        $base = null;
        if ($allocation && $allocation->ip && !in_array($allocation->ip, ['0.0.0.0', '::'], true)) {
            $base = 'http://' . $allocation->ip . ':' . (int) $allocation->port;
        }

        // The count is kept for two seconds only, so the page can ask every few seconds and still see who joins
        // almost as it happens, while ten people looking at the same server cost one request. The maximum
        // never changes while the server runs, so it is kept much longer.
        $playersKey = 'fivem-players:' . $server->uuid;
        $maxKey = 'fivem-max:' . $server->uuid;
        $players = $this->cache->get($playersKey);
        $max = $this->cache->get($maxKey);

        if ($base !== null && ($players === null || $max === null)) {
            [$freshPlayers, $freshMax] = $this->ask($base, $players === null, $max === null);

            if ($players === null) {
                $players = ['count' => $freshPlayers];
                $this->cache->put($playersKey, $players, self::PLAYERS_CACHE_SECONDS);
            }
            if ($max === null) {
                // A maximum that could not be read is tried again soon: the server may just be starting.
                $max = ['value' => $freshMax];
                $this->cache->put($maxKey, $max, $freshMax !== null ? self::MAX_CACHE_SECONDS : self::PLAYERS_CACHE_SECONDS);
            }
        }

        $count = is_array($players) ? $players['count'] : null;
        $limit = is_array($max) ? $max['value'] : null;
        if ($limit === null) {
            $fallback = $this->variable($server, 'MAX_PLAYERS');
            $limit = is_numeric($fallback) && (int) $fallback > 0 ? (int) $fallback : null;
        }

        return [
            'is_fivem' => true,
            'online' => $count !== null,
            'players' => $count,
            'max_players' => $limit,
            'txadmin' => $this->txadmin($server),
        ];
    }

    /**
     * Asks the server itself, both questions at once when both are needed.
     *
     * @return array{0: int|null, 1: int|null} the number of players, and the maximum
     */
    private function ask(string $base, bool $wantPlayers, bool $wantMax): array
    {
        try {
            $responses = Http::pool(function (Pool $pool) use ($base, $wantPlayers, $wantMax) {
                $requests = [];
                if ($wantPlayers) {
                    $requests[] = $pool->as('players')->connectTimeout(2)->timeout(3)->get($base . '/players.json');
                }
                if ($wantMax) {
                    $requests[] = $pool->as('info')->connectTimeout(2)->timeout(3)->get($base . '/info.json');
                }

                return $requests;
            });
        } catch (\Throwable) {
            return [null, null];
        }

        $count = null;
        $list = $this->json($responses['players'] ?? null);
        if (is_array($list) && array_is_list($list)) {
            $count = count($list);
        }

        $info = $this->json($responses['info'] ?? null);
        $limit = is_array($info) ? ($info['vars']['sv_maxClients'] ?? null) : null;

        return [$count, is_numeric($limit) && (int) $limit > 0 ? (int) $limit : null];
    }

    /**
     * Where txAdmin can be opened. It is on its own port, set by the egg's TXADMIN_PORT variable, on the same address
     * as the server. The port has to be one of the server's allocations for it to be reachable from outside.
     *
     * @return array{enabled: bool, url: string|null, port: int|null, port_allocated: bool}
     */
    public function txadmin(Server $server): array
    {
        $flag = $this->variable($server, 'TXADMIN_ENABLE');
        $legacyPort = $this->variable($server, 'TXADMIN_PORT');
        // Current eggs name the port TXHOST_TXA_PORT, older ones TXADMIN_PORT.
        $portValue = $this->variable($server, 'TXHOST_TXA_PORT') ?? $legacyPort;
        $enabled = $flag !== null ? in_array(strtolower($flag), ['1', 'true', 'yes', 'on'], true) : $legacyPort !== null;
        $port = is_numeric($portValue) && (int) $portValue > 0 && (int) $portValue < 65536 ? (int) $portValue : self::DEFAULT_TXADMIN_PORT;

        $host = $enabled ? $this->txadminHost($server) : null;
        if (!$enabled || !$host) {
            return ['enabled' => $enabled, 'url' => null, 'port' => $enabled ? $port : null, 'port_allocated' => false];
        }

        return [
            'enabled' => true,
            'url' => 'http://' . $host . ':' . $port,
            'port' => $port,
            'port_allocated' => $server->allocations->contains(fn ($a) => (int) $a->port === $port),
        ];
    }

    /**
     * The name txAdmin is opened with: a domain rather than the IP of the machine. The domain of the server first,
     * then the name of its node, then the domain of the panel when it is on the same machine, and the IP last.
     */
    private function txadminHost(Server $server): ?string
    {
        $server->loadMissing(['allocation', 'node']);
        $allocation = $server->allocation;
        if (!$allocation) {
            return null;
        }

        // The own domain or the subdomain of the address, when the hosting extension (mi-web) gave it one.
        if (Schema::hasTable('server_custom_domains')) {
            $own = DB::table('server_custom_domains')->where('server_id', $server->id)->where('allocation_id', $allocation->id)
                ->whereNotNull('verified_at')->value('hostname');
            if ($own) {
                return (string) $own;
            }
        }
        if (Schema::hasTable('server_subdomains') && Schema::hasTable('subdomain_domains')) {
            $sub = DB::table('server_subdomains')->join('subdomain_domains', 'subdomain_domains.id', '=', 'server_subdomains.domain_id')
                ->where('server_subdomains.server_id', $server->id)->where('server_subdomains.allocation_id', $allocation->id)
                ->first(['server_subdomains.name', 'subdomain_domains.domain']);
            if ($sub !== null) {
                return $sub->name.'.'.$sub->domain;
            }
        }

        $ip = $allocation->alias ?: $allocation->ip;
        $fqdn = (string) $server->node?->fqdn;
        if ($fqdn !== '' && filter_var($fqdn, FILTER_VALIDATE_IP) === false) {
            return $fqdn;
        }

        $panel = (string) parse_url((string) config('app.url'), PHP_URL_HOST);
        if ($panel !== '' && filter_var($panel, FILTER_VALIDATE_IP) === false) {
            $machine = in_array($ip, ['0.0.0.0', '::'], true) ? $fqdn : $ip;
            $panelIp = $this->cache->remember('panel-ip:' . $panel, 600, fn () => gethostbyname($panel));
            if ($machine !== '' && $panelIp === $machine) {
                return $panel;
            }
        }

        return in_array($ip, ['0.0.0.0', '::'], true) ? ($fqdn ?: null) : $ip;
    }

    /**
     * The value of an egg variable for this server: what was set for it, or the egg's default.
     */
    private function variable(Server $server, string $name): ?string
    {
        $variable = $server->variables->firstWhere('env_variable', $name);
        if ($variable === null) {
            return null;
        }

        $value = $variable->server_value ?? $variable->default_value;

        return $value === null || $value === '' ? null : (string) $value;
    }

    private function json(mixed $response): mixed
    {
        if (!$response instanceof \Illuminate\Http\Client\Response || !$response->successful()) {
            return null;
        }

        return json_decode($response->body(), true);
    }
}
