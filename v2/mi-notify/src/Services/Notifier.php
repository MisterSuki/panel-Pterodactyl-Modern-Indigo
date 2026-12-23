<?php

declare(strict_types=1);

namespace ModernIndigo\Notify\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use ModernIndigo\Notify\Models\PanelNotification;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * The bell of the panel: messages for one person, for the people of a server (its owner and subusers), or for
 * everybody (announcements of the administration: maintenance, updates). Also sends the Discord messages of alerts.
 */
class Notifier
{
    // Announcements older than this are not shown any more; messages to one person are kept as long.
    public const int KEEP_DAYS = 30;

    public function toUser(int $userId, string $kind, string $title, ?string $body = null, ?string $url = null): void
    {
        PanelNotification::query()->create([
            'user_id' => $userId,
            'kind' => in_array($kind, PanelNotification::KINDS, true) ? $kind : 'info',
            'title' => mb_substr($title, 0, 191),
            'body' => $body !== null ? mb_substr($body, 0, 2000) : null,
            'url' => $url,
            'created_at' => now(),
        ]);

        // On the phones and computers where the person turned the notifications on: after the answer of a page (a slow
        // push service never slows the panel), at once in the commands (the watch of the servers). Never blocks the bell.
        $push = function () use ($userId, $title, $body, $url, $kind) {
            try {
                app(WebPush::class)->toUser($userId, $title, $body, $url, $kind);
            } catch (\Throwable) {
                // The bell already has it.
            }
        };
        app()->runningInConsole() ? $push() : app()->terminating($push);
    }

    /**
     * The owner of the server and its subusers.
     */
    public function toServer(Server $server, string $kind, string $title, ?string $body = null, ?string $url = null): void
    {
        $ids = collect([$server->owner_id])->merge($server->subusers()->pluck('user_id'))->unique();
        foreach ($ids as $id) {
            $this->toUser((int) $id, $kind, $title, $body, $url);
        }
    }

    /**
     * A message of AlertTexts to the people of a server, each in their own language.
     */
    public function textToServer(Server $server, string $key, array $vars, string $kind, ?string $url = null): void
    {
        $ids = collect([$server->owner_id])->merge($server->subusers()->pluck('user_id'))->unique();
        foreach (User::query()->whereIn('id', $ids)->get(['id', 'language']) as $user) {
            [$title, $body] = AlertTexts::get($key, $user->language, $vars);
            $this->toUser($user->id, $kind, $title, $body, $url);
        }
    }

    public function textToUser(User $user, string $key, array $vars, string $kind, ?string $url = null): void
    {
        [$title, $body] = AlertTexts::get($key, $user->language, $vars);
        $this->toUser($user->id, $kind, $title, $body, $url);
    }

    public function broadcast(string $kind, string $title, ?string $body = null, ?string $url = null, bool $public = false): PanelNotification
    {
        return PanelNotification::query()->create([
            'user_id' => null,
            'kind' => in_array($kind, PanelNotification::KINDS, true) ? $kind : 'info',
            'title' => mb_substr($title, 0, 191),
            'body' => $body !== null ? mb_substr($body, 0, 2000) : null,
            'url' => $url,
            'public' => $public,
            'created_at' => now(),
        ]);
    }

    /**
     * The latest messages of a person (theirs and the announcements made since they joined), with whether each is read.
     *
     * @return array{unread: int, data: array<int, array<string, mixed>>}
     */
    public function forUser(User $user, int $limit = 30): array
    {
        $since = max(strtotime((string) $user->created_at) ?: 0, now()->subDays(self::KEEP_DAYS)->timestamp);
        $query = PanelNotification::query()
            ->where(fn ($q) => $q->where('user_id', $user->id)->orWhereNull('user_id'))
            ->where('created_at', '>=', date('Y-m-d H:i:s', $since))
            // The ones the person removed from their bell.
            ->whereNotIn('id', DB::table('panel_notification_reads')->where('user_id', $user->id)->whereNotNull('hidden_at')->select('notification_id'));

        $read = DB::table('panel_notification_reads')->where('user_id', $user->id)
            ->whereIn('notification_id', (clone $query)->select('id'))->pluck('notification_id')->flip();
        $total = (clone $query)->count();

        $rows = $query->orderByDesc('created_at')->orderByDesc('id')->limit($limit)->get();

        return [
            'unread' => max(0, $total - $read->count()),
            'data' => $rows->map(fn (PanelNotification $n) => [
                'id' => $n->id,
                'kind' => $n->kind,
                'title' => $n->title,
                'body' => $n->body,
                'url' => $n->url,
                'everyone' => $n->user_id === null,
                'read' => $read->has($n->id),
                'created_at' => $n->created_at?->toAtomString(),
            ])->values()->all(),
        ];
    }

    /**
     * Removes notifications from the bell of a person (and marks them read). An announcement stays for the others.
     *
     * @param int[]|null $ids Null: everything the person can see.
     */
    public function hide(User $user, ?array $ids = null): void
    {
        $query = PanelNotification::query()->where(fn ($q) => $q->where('user_id', $user->id)->orWhereNull('user_id'));
        if ($ids !== null) {
            $query->whereIn('id', $ids);
        }
        $now = now();
        $rows = [];
        foreach ($query->pluck('id') as $id) {
            $rows[] = ['notification_id' => (int) $id, 'user_id' => $user->id, 'hidden_at' => $now];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('panel_notification_reads')->upsert($chunk, ['notification_id', 'user_id'], ['hidden_at']);
        }
    }

    /**
     * @param int[]|null $ids Null: everything the person can see.
     */
    public function markRead(User $user, ?array $ids = null): void
    {
        $query = PanelNotification::query()->where(fn ($q) => $q->where('user_id', $user->id)->orWhereNull('user_id'));
        if ($ids !== null) {
            $query->whereIn('id', $ids);
        }
        $rows = [];
        foreach ($query->pluck('id') as $id) {
            $rows[] = ['notification_id' => (int) $id, 'user_id' => $user->id];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('panel_notification_reads')->insertOrIgnore($chunk);
        }
    }

    /**
     * Sends a message to a Discord webhook, as a Components V2 card: a container with the colour of the alert, its
     * title and text, the time, and a button to open the server in the panel. Never throws: an alert that cannot be
     * sent is only written in the log.
     */
    public function discord(string $webhook, string $title, string $body, string $kind = 'info', ?string $link = null, ?string $linkLabel = null): bool
    {
        $colors = ['success' => 0x30D158, 'warning' => 0xFF9F0A, 'danger' => 0xFF453A, 'info' => 0x0A84FF];
        $icons = ['success' => '🟢', 'warning' => '🟠', 'danger' => '🔴', 'info' => '🔵'];

        $card = [
            ['type' => 10, 'content' => mb_substr('### ' . ($icons[$kind] ?? $icons['info']) . ' ' . $title, 0, 300)],
        ];
        if ($body !== '') {
            $card[] = ['type' => 10, 'content' => mb_substr($body, 0, 2000)];
        }
        $card[] = ['type' => 14, 'divider' => true, 'spacing' => 1];
        $card[] = ['type' => 10, 'content' => '-# ' . mb_substr((string) config('app.name', 'Pterodactyl'), 0, 80) . ' · <t:' . time() . ':f>'];

        $button = null;
        if ($link && filter_var($link, FILTER_VALIDATE_URL) && preg_match('#^https?://#i', $link)) {
            $button = ['type' => 1, 'components' => [
                ['type' => 2, 'style' => 5, 'label' => mb_substr($linkLabel ?: 'Open in the panel', 0, 80), 'url' => $link],
            ]];
        }

        // Webhooks that are not owned by an application need this to show components (only non-interactive ones,
        // like link buttons).
        $url = $webhook . (str_contains($webhook, '?') ? '&' : '?') . 'with_components=true';
        $payload = fn (bool $withButton) => [
            'username' => mb_substr((string) config('app.name', 'Pterodactyl'), 0, 80),
            'flags' => 1 << 15,
            'components' => [[
                'type' => 17,
                'accent_color' => $colors[$kind] ?? $colors['info'],
                'components' => $withButton && $button ? array_merge($card, [$button]) : $card,
            ]],
            'allowed_mentions' => ['parse' => []],
        ];

        try {
            $response = Http::connectTimeout(3)->timeout(5)->post($url, $payload(true));
            // Discord refuses the whole message when the link is not one it accepts (a local address, for example).
            if ($response->status() === 400 && $button) {
                $response = Http::connectTimeout(3)->timeout(5)->post($url, $payload(false));
            }
            if (!$response->successful()) {
                Log::info('A Discord alert was refused.', ['status' => $response->status(), 'body' => mb_substr($response->body(), 0, 500)]);
            }

            return $response->successful();
        } catch (\Throwable $exception) {
            Log::info('A Discord alert could not be sent.', ['error' => $exception->getMessage()]);

            return false;
        }
    }

    public function prune(): void
    {
        PanelNotification::query()->where('created_at', '<', now()->subDays(self::KEEP_DAYS + 30))->delete();
    }

    /**
     * @return Collection<int, PanelNotification>
     */
    public function publicAnnouncements(int $days = 7): Collection
    {
        return PanelNotification::query()->whereNull('user_id')->where('public', true)
            ->where('created_at', '>=', now()->subDays($days))->orderByDesc('created_at')->limit(10)->get();
    }
}
