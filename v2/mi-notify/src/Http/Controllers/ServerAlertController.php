<?php

declare(strict_types=1);

namespace ModernIndigo\Notify\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use ModernIndigo\Notify\Models\ServerAlert;
use ModernIndigo\Notify\Services\ServerWatcher;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/** The alerts of a server: which ones, and where (the bell, Discord, a private message of the bot). */
class ServerAlertController
{
    public function __construct(private readonly ServerWatcher $watcher) {}

    public function show(Request $request, Server $server): JsonResponse
    {
        $this->allowed($request, $server);

        return new JsonResponse($this->payload($server));
    }

    public function update(Request $request, Server $server): JsonResponse
    {
        $this->allowed($request, $server);
        $data = $request->validate([
            'webhook' => ['nullable', 'string', 'max:300'],
            'keep_webhook' => ['sometimes', 'boolean'],
            'events' => ['required', 'array'],
            'events.*' => ['boolean'],
        ]);

        $alert = ServerAlert::query()->firstOrNew(['server_id' => $server->id]);
        $webhook = trim((string) ($data['webhook'] ?? ''));
        if ($webhook !== '') {
            if (! ServerAlert::validWebhook($webhook)) {
                throw ValidationException::withMessages(['webhook' => 'This is not a Discord webhook address (https://discord.com/api/webhooks/…).']);
            }
            $alert->setWebhookUrl($webhook);
        } elseif (! $request->boolean('keep_webhook')) {
            $alert->setWebhookUrl(null);
        }
        $events = [];
        foreach (array_keys(ServerAlert::DEFAULTS) as $key) {
            $events[$key] = (bool) ($data['events'][$key] ?? false);
        }
        $alert->events = (string) json_encode($events);
        $alert->save();

        return new JsonResponse($this->payload($server));
    }

    public function test(Request $request, Server $server): JsonResponse
    {
        $user = $this->allowed($request, $server);
        $webhook = ServerAlert::query()->where('server_id', $server->id)->first()?->webhookUrl();
        if (! $webhook) {
            return new JsonResponse(['message' => 'Save a Discord webhook first.'], 422);
        }
        if (! $this->watcher->test($server, $webhook, $user->language)) {
            return new JsonResponse(['message' => 'Discord did not accept the message. Check the webhook address.'], 422);
        }

        return new JsonResponse(['sent' => true]);
    }

    /** @return array{events: array<string, bool>, webhook: bool, discord: bool} */
    private function payload(Server $server): array
    {
        $alert = ServerAlert::query()->where('server_id', $server->id)->first();

        return [
            'events' => ($alert ?? new ServerAlert())->settings(),
            'webhook' => $alert?->webhookUrl() !== null,
            // The private message of the bot needs the extension mi-support and a Discord account linked by the owner.
            'discord' => class_exists('ModernIndigo\\Support\\Services\\DiscordBot') && Schema::hasTable('mi_discord_links'),
        ];
    }

    private function allowed(Request $request, Server $server): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->can('settings.rename', $server), 403);

        return $user;
    }
}
