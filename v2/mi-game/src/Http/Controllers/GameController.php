<?php

declare(strict_types=1);

namespace ModernIndigo\Game\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use ModernIndigo\Game\Services\FiveMStatus;
use ModernIndigo\Game\Services\PlayerCounter;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * The players of a server, live and over time, its txAdmin, and what it used: anyone who can open its console sees
 * them, as on 1.x.
 */
class GameController
{
    public function __construct(private readonly PlayerCounter $counter, private readonly FiveMStatus $fivem) {}

    /**
     * The players on the server right now (asked every few seconds while a page shows them). The count is also
     * written in the statistics every 5 minutes, so they fill even when the scheduled task of the panel does not run.
     */
    public function live(Request $request, Server $server): JsonResponse
    {
        $this->allowed($request, $server);
        $count = $this->counter->count($server);
        if ($count !== null) {
            $this->counter->record($server, $count);
        }

        return new JsonResponse([
            'online' => $count !== null,
            'players' => $count['players'] ?? null,
            'max_players' => $count['max_players'] ?? null,
            'via' => $count['via'] ?? null,
            'at' => now()->toAtomString(),
        ]);
    }

    /** The number of connected players and the txAdmin address of a FiveM server. Nothing is contacted for others. */
    public function fivem(Request $request, Server $server): JsonResponse
    {
        $this->allowed($request, $server);
        $this->fivem->prepare($server);

        return new JsonResponse($this->fivem->status($server));
    }

    /**
     * How many players were on the server: the curve of the last day, week or month, the peak, the average, and how
     * busy each hour of the day is (from the last week).
     */
    public function players(Request $request, Server $server): JsonResponse
    {
        $this->allowed($request, $server);
        [$range, $since, $bucket] = $this->range($request);

        $rows = DB::table('server_player_samples')->where('server_id', $server->id)
            ->where('created_at', '>=', $since)->orderBy('created_at')->get(['players', 'max_players', 'created_at']);

        $buckets = [];
        foreach ($rows as $row) {
            $key = intdiv((int) strtotime((string) $row->created_at), $bucket) * $bucket;
            $buckets[$key][] = (int) $row->players;
        }
        $points = [];
        for ($t = intdiv($since->timestamp, $bucket) * $bucket; $t <= time(); $t += $bucket) {
            $values = $buckets[$t] ?? null;
            $points[] = ['at' => date(DATE_ATOM, $t), 'players' => $values ? round(array_sum($values) / count($values), 1) : null, 'peak' => $values ? max($values) : null];
        }

        $week = DB::table('server_player_samples')->where('server_id', $server->id)
            ->where('created_at', '>=', now()->subDays(7))->get(['players', 'created_at']);
        $hours = array_fill(0, 24, []);
        foreach ($week as $row) {
            $hours[(int) date('G', (int) strtotime((string) $row->created_at))][] = (int) $row->players;
        }

        $values = $rows->pluck('players')->map(fn ($v): int => (int) $v);
        $max = $rows->whereNotNull('max_players')->last()?->max_players;

        return new JsonResponse([
            'range' => $range,
            'samples' => $rows->count(),
            'peak' => $values->max() ?? 0,
            'average' => $values->count() ? round((float) $values->avg(), 1) : 0,
            'max_players' => $max !== null ? (int) $max : null,
            'points' => $points,
            'hours' => array_map(fn (array $list) => $list ? round(array_sum($list) / count($list), 1) : null, $hours),
            'timezone' => date_default_timezone_get(),
        ]);
    }

    /**
     * What the server used over a day, a week or a month: processor and memory (average and peak of each slot), disk,
     * and how much of the time it was running.
     */
    public function resources(Request $request, Server $server): JsonResponse
    {
        $this->allowed($request, $server);
        [$range, $since, $bucket] = $this->range($request);

        $rows = DB::table('server_resource_samples')->where('server_id', $server->id)
            ->where('created_at', '>=', $since)->orderBy('created_at')->get(['cpu', 'memory', 'disk', 'created_at']);

        $buckets = [];
        foreach ($rows as $row) {
            $key = intdiv((int) strtotime((string) $row->created_at), $bucket) * $bucket;
            $buckets[$key][] = $row;
        }
        $points = [];
        for ($t = intdiv($since->timestamp, $bucket) * $bucket; $t <= time(); $t += $bucket) {
            $list = $buckets[$t] ?? [];
            $cpu = array_map(fn ($r): float => (int) $r->cpu / 10, $list);
            $memory = array_map(fn ($r): int => (int) $r->memory, $list);
            $points[] = [
                'at' => date(DATE_ATOM, $t),
                'cpu' => $cpu ? round(array_sum($cpu) / count($cpu), 1) : null,
                'cpu_peak' => $cpu ? max($cpu) : null,
                'memory' => $memory ? (int) round(array_sum($memory) / count($memory)) : null,
                'memory_peak' => $memory ? max($memory) : null,
            ];
        }

        $cpu = $rows->map(fn ($r): float => (int) $r->cpu / 10);
        $memory = $rows->map(fn ($r): int => (int) $r->memory);
        $last = $rows->last();
        // One sample every 5 minutes while the server runs: the share of the slots that have one, counted from the first
        // sample ever written for the server.
        $first = DB::table('server_resource_samples')->where('server_id', $server->id)->min('created_at');
        $from = max($since->timestamp, $first ? (int) strtotime((string) $first) : time());
        $expected = max(1, intdiv(time() - $from, 300) + 1);

        return new JsonResponse([
            'range' => $range,
            'samples' => $rows->count(),
            'cpu' => ['average' => $cpu->count() ? round((float) $cpu->avg(), 1) : 0, 'peak' => $cpu->max() ?? 0, 'limit' => (int) $server->cpu],
            'memory' => ['average' => $memory->count() ? (int) round((float) $memory->avg()) : 0, 'peak' => $memory->max() ?? 0, 'limit' => (int) $server->memory],
            'disk' => ['used' => $last ? (int) $last->disk : 0, 'limit' => (int) $server->disk],
            'uptime' => min(100, round($rows->count() / $expected * 100, 1)),
            'points' => $points,
        ]);
    }

    /**
     * A day in slots of 15 minutes, a week in slots of 2 hours, a month in slots of 6 hours.
     *
     * @return array{0: string, 1: CarbonInterface, 2: int}
     */
    private function range(Request $request): array
    {
        return match ($request->query('range')) {
            '30d' => ['30d', now()->subDays(30), 21600],
            '7d' => ['7d', now()->subDays(7), 7200],
            default => ['24h', now()->subDay(), 900],
        };
    }

    private function allowed(Request $request, Server $server): void
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->can('websocket.connect', $server), 403);
    }
}
