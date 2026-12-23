<?php

declare(strict_types=1);

namespace ModernIndigo\Web\Services;

use Carbon\CarbonInterval;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use ModernIndigo\Web\Models\WebsiteMonitor;
use Pterodactyl\Contracts\Servers\ReadsServerState;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Throwable;

/**
 * Watches the websites: every few minutes the panel opens each running site at its address. Two failed visits in a
 * row and its owner gets an email; another when it answers again, and one when its certificate is about to end.
 */
class WebsiteMonitorService
{
    public const int FAILURES = 2;

    public const int TIMEOUT = 10;

    public const int SSL_WARN_DAYS = 10;

    public function __construct(private readonly WebHostingService $web) {}

    /** One round over every website. Returns how many were visited. */
    public function run(): int
    {
        $servers = Server::query()->with('egg')->get()->filter(fn (Server $server): bool => WebHostingService::isWebsite($server));
        $targets = [];
        foreach ($servers as $server) {
            $monitor = WebsiteMonitor::query()->firstOrNew(['server_id' => $server->id]);
            $url = $this->web->primaryUrl($server);
            if ($url === null) {
                $monitor->forceFill(['url' => null, 'state' => 'no_domain', 'failures' => 0, 'down_since' => null, 'alerted' => false])->save();

                continue;
            }
            if (! $this->running($server)) {
                $monitor->forceFill(['url' => $url, 'state' => 'stopped', 'failures' => 0, 'down_since' => null, 'alerted' => false, 'last_checked_at' => now()])->save();

                continue;
            }
            $targets[] = [$server, $monitor, $url];
        }

        foreach (array_chunk($targets, 20) as $chunk) {
            $responses = Http::pool(fn (Pool $pool) => array_map(
                fn (array $target) => $pool->as((string) $target[0]->id)
                    ->timeout(self::TIMEOUT)->connectTimeout(5)
                    ->withUserAgent('Mozilla/5.0 (compatible; PanelMonitor/1.0)')
                    ->withOptions(['allow_redirects' => ['max' => 5]])
                    ->get($target[2]),
                $chunk
            ));
            foreach ($chunk as [$server, $monitor, $url]) {
                $this->record($server, $monitor, $url, $responses[(string) $server->id] ?? null);
            }
        }

        DB::table('website_monitor_samples')->where('created_at', '<', now()->subDays(8))->delete();

        return count($targets);
    }

    public function record(Server $server, WebsiteMonitor $monitor, string $url, mixed $response): void
    {
        // A 4xx is still a site that answers (a page that asks to sign in, a missing page…).
        $ok = $response instanceof Response && $response->status() < 500;
        $ms = $response instanceof Response && $response->transferStats ? (int) round($response->transferStats->getTransferTime() * 1000) : null;
        $reason = $ok ? null : ($response instanceof Response ? 'HTTP '.$response->status() : $this->reason($response));

        DB::table('website_monitor_samples')->insert(['server_id' => $server->id, 'ok' => $ok, 'ms' => $ms, 'created_at' => now()]);

        $monitor->forceFill([
            'url' => $url,
            'status_code' => $response instanceof Response ? $response->status() : null,
            'response_ms' => $ms,
            'last_error' => $reason,
            'last_checked_at' => now(),
        ]);

        if ($ok) {
            if ($monitor->alerted && $monitor->down_since !== null) {
                $this->alert($server, 'up', ['url' => $url, 'duration' => $this->duration((int) $monitor->down_since->diffInSeconds(now()))]);
            }
            $monitor->forceFill(['state' => 'up', 'failures' => 0, 'down_since' => null, 'alerted' => false]);
        } else {
            $failures = $monitor->failures + 1;
            $monitor->forceFill(['state' => 'down', 'failures' => min(255, $failures), 'down_since' => $monitor->down_since ?? now()]);
            if ($failures >= self::FAILURES && ! $monitor->alerted) {
                $this->alert($server, 'down', ['url' => $url, 'reason' => (string) $reason]);
                $monitor->alerted = true;
            }
        }

        if (str_starts_with($url, 'https://') && ($monitor->ssl_checked_at === null || $monitor->ssl_checked_at->lt(now()->subHours(12)))) {
            $end = $this->certificateEnd((string) parse_url($url, PHP_URL_HOST));
            $monitor->forceFill(['ssl_checked_at' => now(), 'ssl_expires_at' => $end]);
            if ($end !== null) {
                $days = (int) floor(now()->diffInSeconds($end, false) / 86400);
                if ($days <= self::SSL_WARN_DAYS && ($monitor->ssl_warned_at === null || $monitor->ssl_warned_at->lt(now()->subDay()))) {
                    $this->alert($server, 'ssl', ['url' => $url, 'date' => $end->format('d/m/Y'), 'days' => max(0, $days)]);
                    $monitor->ssl_warned_at = now();
                }
            }
        }

        $monitor->save();
    }

    /** @return array<string, mixed> */
    public function present(Server $server): array
    {
        $monitor = WebsiteMonitor::query()->find($server->id);
        $uptime = function (int $hours) use ($server): ?float {
            $row = DB::table('website_monitor_samples')->where('server_id', $server->id)->where('created_at', '>=', now()->subHours($hours))
                ->selectRaw('COUNT(*) as total, SUM(CASE WHEN ok THEN 1 ELSE 0 END) as up')->first();

            return $row !== null && (int) $row->total > 0 ? round((int) $row->up / (int) $row->total * 100, 2) : null;
        };
        $average = DB::table('website_monitor_samples')->where('server_id', $server->id)->where('created_at', '>=', now()->subDay())->where('ok', true)->avg('ms');

        return [
            'url' => $monitor?->url,
            'state' => $monitor->state ?? 'unknown',
            'status_code' => $monitor?->status_code,
            'response_ms' => $monitor?->response_ms,
            'average_ms' => $average !== null ? (int) round((float) $average) : null,
            'down_since' => $monitor?->down_since?->toAtomString(),
            'last_error' => $monitor?->last_error,
            'last_checked_at' => $monitor?->last_checked_at?->toAtomString(),
            'ssl_expires_at' => $monitor?->ssl_expires_at?->toAtomString(),
            'uptime_24h' => $uptime(24),
            'uptime_7d' => $uptime(24 * 7),
        ];
    }

    /** When the certificate a site shows ends (read straight from the site, port 443). */
    public function certificateEnd(string $host): ?Carbon
    {
        if ($host === '') {
            return null;
        }
        $context = stream_context_create(['ssl' => [
            'capture_peer_cert' => true,
            'verify_peer' => false,
            'verify_peer_name' => false,
            'SNI_enabled' => true,
            'peer_name' => $host,
        ]]);
        $client = @stream_socket_client('ssl://'.$host.':443', $errno, $error, 8, STREAM_CLIENT_CONNECT, $context);
        if ($client === false) {
            return null;
        }
        $certificate = stream_context_get_params($client)['options']['ssl']['peer_certificate'] ?? null;
        fclose($client);
        $info = $certificate ? openssl_x509_parse($certificate) : false;

        return is_array($info) && isset($info['validTo_time_t']) ? Carbon::createFromTimestamp((int) $info['validTo_time_t']) : null;
    }

    /** A site that is not running is not "down": nobody is warned about a site its owner stopped. */
    private function running(Server $server): bool
    {
        if ($server->status !== null) {
            return false;
        }

        try {
            return app(ReadsServerState::class)->read($server)->state === 'running';
        } catch (Throwable) {
            // The node does not answer: the visit says whether the site does.
            return true;
        }
    }

    /** @param array<string, mixed> $vars */
    private function alert(Server $server, string $kind, array $vars): void
    {
        $owner = User::query()->find($server->owner_id);
        if (! $owner instanceof User || $owner->email === '') {
            return;
        }
        $locale = $owner->language ?: (string) config('app.locale', 'en');
        $vars['name'] = $server->name;

        // The bell, the phones and Discord, as the alerts of the server want (extension mi-notify), as on 1.x.
        $watcher = 'ModernIndigo\\Notify\\Services\\ServerWatcher';
        if (class_exists($watcher)) {
            try {
                app($watcher)->alertWebsite($server, $kind === 'down' ? 'site_down' : 'site_up', $vars);
            } catch (Throwable $exception) {
                Log::info('A website alert could not reach the bell.', ['server' => $server->id, 'error' => $exception->getMessage()]);
            }
        }

        try {
            Mail::raw(
                (string) trans('ext-mi-web::messages.alerts.'.$kind.'.body', $vars, $locale),
                fn ($message) => $message->to($owner->email)->subject((string) trans('ext-mi-web::messages.alerts.'.$kind.'.subject', $vars, $locale)),
            );
        } catch (Throwable $exception) {
            Log::info('A website alert could not be sent.', ['server' => $server->id, 'error' => $exception->getMessage()]);
        }
    }

    private function reason(mixed $error): string
    {
        $message = $error instanceof Throwable ? $error->getMessage() : '';

        return match (true) {
            str_contains($message, 'timed out') => 'timeout',
            str_contains($message, 'resolve host') => 'dns',
            str_contains($message, 'Connection refused') => 'refused',
            str_contains($message, 'SSL') || str_contains($message, 'certificate') => 'https',
            default => 'unreachable',
        };
    }

    private function duration(int $seconds): string
    {
        return CarbonInterval::seconds(max(60, $seconds))->cascade()->forHumans(['short' => true, 'parts' => 2]);
    }
}
