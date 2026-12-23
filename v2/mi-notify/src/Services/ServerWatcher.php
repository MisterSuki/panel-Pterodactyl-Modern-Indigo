<?php

declare(strict_types=1);

namespace ModernIndigo\Notify\Services;

use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use ModernIndigo\Notify\Models\ServerAlert;
use Pterodactyl\Models\ActivityLog;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Daemon\DaemonConnection;
use Throwable;

/**
 * Looks at every server once a minute (one request per node) and sends the alerts of the servers (crash, start, stop,
 * memory and disk almost full) to the bell, the phones, Discord. Every five minutes it also notes whether each node and
 * each Proxmox node of the VPS answered, for the status page.
 *
 * A server that goes offline is only called "crashed" a minute later: a stop asked from the console reaches the panel
 * as an activity of the server, about a minute after it happened.
 */
class ServerWatcher
{
    private const int STATE_TTL = 86400;

    // An alert of memory or disk is sent again after this many seconds at most.
    private const int FULL_REPEAT = 21600;

    /** @var (\Closure(Node): array<string, array{state: string, memory: int, memory_limit: int, disk: int, uptime: int}>)|null */
    private ?\Closure $states = null;

    public function __construct(private CacheRepository $cache, private Notifier $notifier) {}

    /** For the tests: what Wings would answer for a node. */
    public function fakeStates(\Closure $states): void
    {
        $this->states = $states;
    }

    /** Marks that a power action was asked for the server from the panel, so stopping is not a crash. */
    public function markPowerAction(Server $server): void
    {
        $this->cache->put('mi-notify:power:'.$server->uuid, time(), 600);
    }

    /**
     * A power action asked from the panel (its buttons or the API): its alert is sent at once, instead of when the
     * watch sees the server change a minute later.
     */
    public function powerAction(Server $server, string $signal, ?string $by): void
    {
        $this->markPowerAction($server);
        $event = match ($signal) {
            'start' => 'power_start',
            'restart' => 'power_restart',
            'stop' => 'power_stop',
            'kill' => 'power_kill',
            default => null,
        };
        if ($event === null) {
            return;
        }
        $alert = ServerAlert::query()->where('server_id', $server->id)->first();
        $this->fire($server, $by !== null ? $event : $event.'_auto', ($alert ?? new ServerAlert())->settings(), $alert, $by !== null ? ['by' => $by] : []);
    }

    public function run(bool $sample): void
    {
        $alerts = ServerAlert::query()->get()->keyBy('server_id');

        foreach (Node::query()->get() as $node) {
            try {
                $states = $this->states !== null ? ($this->states)($node) : $this->wings($node);
                $online = true;
            } catch (Throwable) {
                $states = [];
                $online = false;
            }
            if ($sample) {
                DB::table('node_status_samples')->insert(['node_id' => $node->id, 'online' => $online, 'created_at' => now()]);
            }
            $this->cache->put('watch:node:'.$node->id, ['online' => $online, 'at' => time()], 900);
            if (! $online || $node->maintenance_mode) {
                continue;
            }

            foreach (Server::query()->where('node_id', $node->id)->whereNull('status')->get() as $server) {
                /** @var Server $server */
                $state = $states[$server->uuid] ?? null;
                if ($state === null) {
                    continue;
                }
                try {
                    $alert = $alerts->get($server->id);
                    $this->watch($server, $state, ($alert ?? new ServerAlert())->settings(), $alert);
                } catch (Throwable $exception) {
                    Log::info('A server could not be watched.', ['server' => $server->uuid, 'error' => $exception->getMessage()]);
                }
            }
        }

        if ($sample) {
            $this->sampleProxmox();
        }
        if ($sample && (int) date('i') < 5 && (int) date('G') === 3) {
            DB::table('node_status_samples')->where('created_at', '<', now()->subDays(30))->delete();
            DB::table('proxmox_node_samples')->where('created_at', '<', now()->subDays(30))->delete();
            $this->notifier->prune();
        }
    }

    /**
     * Sends an alert of the monitor of the websites (down, up again, certificate expiring), like the other alerts.
     *
     * @param  array<string, string|int>  $vars
     */
    public function alertWebsite(Server $server, string $event, array $vars = []): void
    {
        $alert = ServerAlert::query()->where('server_id', $server->id)->first();
        $this->fire($server, $event, ($alert ?? new ServerAlert())->settings(), $alert, $vars);
    }

    /**
     * Sends the test message of the alerts to the Discord webhook of the server.
     */
    public function test(Server $server, string $webhook, ?string $language): bool
    {
        [$title, $body] = AlertTexts::get('test', $language, ['name' => $server->name]);
        [$open] = AlertTexts::get('open', $language);

        return $this->notifier->discord($webhook, $title, $body, 'info', $this->panelUrl($server), $open);
    }

    /**
     * All the servers of a node in one request: their state and what they use.
     *
     * @return array<string, array{state: string, memory: int, memory_limit: int, disk: int, uptime: int}>
     */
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
                'memory' => (int) ($use['memory_bytes'] ?? 0),
                'memory_limit' => (int) ($use['memory_limit_bytes'] ?? 0),
                'disk' => (int) ($use['disk_bytes'] ?? 0),
                'uptime' => (int) ($use['uptime'] ?? 0),
            ];
        }

        return $out;
    }

    /**
     * @param  array{state: string, memory: int, memory_limit: int, disk: int, uptime: int}  $now
     * @param  array<string, bool>  $settings
     */
    private function watch(Server $server, array $now, array $settings, ?ServerAlert $alert): void
    {
        $key = 'mi-notify:state:'.$server->uuid;
        $before = $this->cache->get($key);
        $this->cache->put($key, ['state' => $now['state'], 'uptime' => $now['uptime'], 'at' => time()], self::STATE_TTL);

        // A stop seen last time, now decided: crash or wanted.
        $pending = $this->cache->get('mi-notify:offline:'.$server->uuid);
        if (is_int($pending) && time() - $pending >= 50) {
            $this->cache->forget('mi-notify:offline:'.$server->uuid);
            // A stop asked from the panel was already announced when it was asked.
            if (! $this->panelAskedSince($server, $pending - 180)) {
                $this->fire($server, $this->powerAskedSince($server, $pending - 180) ? 'stop' : 'crash', $settings, $alert);
            }
        }

        if (is_array($before)) {
            $was = $before['state'];
            if ($now['state'] === 'offline' && in_array($was, ['running', 'starting'], true)) {
                $this->cache->put('mi-notify:offline:'.$server->uuid, time(), 900);
            } elseif ($now['state'] === 'running' && in_array($was, ['offline', 'starting'], true)) {
                if (! $this->panelAskedSince($server, (int) $before['at'] - 60)) {
                    $this->fire($server, 'start', $settings, $alert);
                }
            } elseif ($now['state'] === 'running' && $was === 'running' && $now['uptime'] > 0 && $now['uptime'] + 30000 < (int) $before['uptime']) {
                // Still running, but it started again since last time: restarted by Wings after a crash, unless asked.
                if (! $this->powerAskedSince($server, (int) $before['at'] - 60)) {
                    $this->fire($server, 'crash_restart', $settings, $alert);
                }
            }
        }

        if ($now['state'] !== 'running') {
            return;
        }
        if ($now['memory_limit'] > 0 && $now['memory'] / $now['memory_limit'] >= 0.9) {
            $this->fireOnce($server, 'memory', $settings, $alert, $now['memory'], $now['memory_limit']);
        }
        $diskLimit = (int) $server->disk * 1024 * 1024;
        if ($diskLimit > 0 && $now['disk'] / $diskLimit >= 0.9) {
            $this->fireOnce($server, 'disk', $settings, $alert, $now['disk'], $diskLimit);
        }
    }

    private function panelAskedSince(Server $server, int $since): bool
    {
        $marked = $this->cache->get('mi-notify:power:'.$server->uuid);

        return is_int($marked) && $marked >= $since;
    }

    private function powerAskedSince(Server $server, int $since): bool
    {
        if ($this->panelAskedSince($server, $since)) {
            return true;
        }

        return ActivityLog::query()
            ->where('event', 'like', 'server:power.%')
            ->where('timestamp', '>=', date('Y-m-d H:i:s', $since))
            ->whereHas('subjects', fn ($query) => $query->where('subject_type', $server->getMorphClass())->where('subject_id', $server->id))
            ->exists();
    }

    /** @param  array<string, bool>  $settings */
    private function fireOnce(Server $server, string $event, array $settings, ?ServerAlert $alert, int $used, int $limit): void
    {
        $key = "mi-notify:full:$event:".$server->uuid;
        if ($this->cache->has($key)) {
            return;
        }
        $this->cache->put($key, true, self::FULL_REPEAT);
        $this->fire($server, $event, $settings, $alert, ['used' => $this->size($used), 'limit' => $this->size($limit)]);
    }

    /**
     * Sends one alert where the server wants it: the bell and phones of its people, its Discord webhook, a private
     * message of the Discord bot (extension mi-support) to its owner.
     *
     * @param  array<string, bool>  $settings
     * @param  array<string, string|int>  $vars
     */
    private function fire(Server $server, string $event, array $settings, ?ServerAlert $alert, array $vars = []): void
    {
        $setting = match (true) {
            $event === 'crash_restart' => 'crash',
            in_array($event, ['site_down', 'site_up', 'ssl_expiring'], true) => 'site',
            str_starts_with($event, 'power_start'), str_starts_with($event, 'power_restart') => 'start',
            str_starts_with($event, 'power_') => 'stop',
            default => $event,
        };
        if (empty($settings[$setting])) {
            return;
        }
        $vars['name'] = $server->name;
        $kind = match ($event) {
            'crash', 'crash_restart', 'site_down' => 'danger',
            'memory', 'disk', 'power_kill', 'power_kill_auto', 'ssl_expiring' => 'warning',
            'start', 'power_start', 'power_start_auto', 'power_restart', 'power_restart_auto', 'site_up' => 'success',
            default => 'info',
        };
        $url = '/server/'.$server->uuidShort;

        if ($settings['bell']) {
            $this->notifier->textToServer($server, $event, $vars, $kind, $url);
        }
        $webhook = $alert?->webhookUrl();
        if ($webhook) {
            $language = (string) config('app.locale', 'en');
            [$title, $body] = AlertTexts::get($event, $language, $vars);
            [$open] = AlertTexts::get('open', $language);
            $this->notifier->discord($webhook, $title, $body, $kind, $this->panelUrl($server), $open);
        }
        if (! empty($settings['dm'])) {
            $this->directMessage($server, $event, $vars, $kind);
        }
    }

    /** @param  array<string, string|int>  $vars */
    private function directMessage(Server $server, string $event, array $vars, string $kind): void
    {
        $bot = 'ModernIndigo\\Support\\Services\\DiscordBot';
        if (! class_exists($bot) || ! Schema::hasTable('mi_discord_links')) {
            return;
        }
        $discordId = DB::table('mi_discord_links')->where('user_id', $server->owner_id)->value('discord_id');
        $owner = User::query()->where('id', $server->owner_id)->first();
        if (! is_string($discordId) || $discordId === '' || $owner === null) {
            return;
        }
        try {
            [$title, $body] = AlertTexts::get($event, $owner->language, $vars);
            [$open] = AlertTexts::get('open', $owner->language);
            $link = $bot::link($open, $this->panelUrl($server));
            app($bot)->directMessage($discordId, $bot::card($title, [$body], $kind, array_filter([$link])));
        } catch (Throwable $exception) {
            Log::info('A Discord private message could not be sent.', ['server' => $server->uuid, 'error' => $exception->getMessage()]);
        }
    }

    /**
     * Whether each Proxmox node of the VPS (extension mi-vps) answers, for the status page.
     */
    private function sampleProxmox(): void
    {
        $service = 'ModernIndigo\\Vps\\Services\\ProxmoxService';
        $model = 'ModernIndigo\\Vps\\Models\\Host';
        if (! class_exists($service) || ! class_exists($model) || ! Schema::hasTable('proxmox_hosts')) {
            return;
        }

        $rows = [];
        foreach ($model::query()->get() as $host) {
            $state = [];
            try {
                foreach (app($service)->client($host)->nodes() as $node) {
                    $name = (string) ($node['node'] ?? '');
                    if ($name !== '') {
                        $state[$name] = ($node['status'] ?? '') === 'online';
                    }
                }
            } catch (Throwable) {
                // The host does not answer: its nodes are down (the ones seen this week, or the host itself).
                foreach (DB::table('proxmox_node_samples')->where('host_id', $host->id)->where('created_at', '>=', now()->subDays(7))->distinct()->pluck('node') as $name) {
                    $state[(string) $name] = false;
                }
                if ($state === []) {
                    $state[mb_substr((string) $host->name, 0, 64)] = false;
                }
            }
            $this->cache->put('watch:proxmox:'.$host->id, ['nodes' => $state, 'at' => time()], 900);
            foreach ($state as $name => $online) {
                $rows[] = ['host_id' => $host->id, 'node' => mb_substr((string) $name, 0, 64), 'online' => $online, 'created_at' => now()];
            }
        }
        if ($rows !== []) {
            DB::table('proxmox_node_samples')->insert($rows);
        }
    }

    private function panelUrl(Server $server): string
    {
        return rtrim((string) config('app.url'), '/').'/server/'.$server->uuidShort;
    }

    private function size(int $bytes): string
    {
        return $bytes >= 1073741824 ? round($bytes / 1073741824, 1).' GB' : round($bytes / 1048576).' MB';
    }
}
