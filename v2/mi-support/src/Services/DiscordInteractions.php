<?php

declare(strict_types=1);

namespace ModernIndigo\Support\Services;

use Illuminate\Database\Eloquent\Builder;
use ModernIndigo\Support\Models\DiscordLink;
use Pterodactyl\Contracts\Servers\ReadsServerState;
use Pterodactyl\Contracts\Servers\SendsServerPower;
use Pterodactyl\Data\ServerState;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Throwable;

/**
 * What the bot answers. The person is found by the Discord account they linked on their Account page; a server is only
 * shown or driven with the rights the person has on it in the panel.
 */
class DiscordInteractions
{
    private const int PING = 1;

    private const int BUTTON = 3;

    private const int AUTOCOMPLETE = 4;

    /** Discord waits 3 seconds for an answer: the list stops asking the nodes after this. */
    private const float LIST_BUDGET_SECONDS = 1.8;

    private const array ICONS = ['running' => '🟢', 'starting' => '🟡', 'stopping' => '🟡', 'offline' => '🔴', 'suspended' => '🟣', 'unknown' => '⚪'];

    private string $locale = 'en';

    public function __construct(
        private readonly ReadsServerState $states,
        private readonly SendsServerPower $power,
    ) {}

    /**
     * @param  array<string, mixed>  $interaction
     * @return array<string, mixed>
     */
    public function handle(array $interaction): array
    {
        $type = (int) ($interaction['type'] ?? 0);
        if ($type === self::PING) {
            return ['type' => 1];
        }

        $this->locale = str_starts_with((string) ($interaction['locale'] ?? ''), 'fr') ? 'fr' : 'en';
        $discordId = (string) ($interaction['member']['user']['id'] ?? $interaction['user']['id'] ?? '');
        $userId = $discordId === '' ? null : DiscordLink::query()->where('discord_id', $discordId)->value('user_id');
        $user = $userId === null ? null : User::query()->find($userId);

        if ($type === self::AUTOCOMPLETE) {
            return ['type' => 8, 'data' => ['choices' => $user instanceof User ? $this->choices($user, $this->focused($interaction)) : []]];
        }

        if (! $user instanceof User) {
            $link = DiscordBot::link($this->word('link'), mb_rtrim((string) config('app.url'), '/').'/account');

            return $this->reply($this->card('not_linked', 'warning', array_values(array_filter([$link]))));
        }

        if ($type === self::BUTTON) {
            // p:<signal>:<server> for a power button, s:<server> to refresh the card.
            $parts = explode(':', (string) ($interaction['data']['custom_id'] ?? ''));
            $server = $this->server($user, (string) end($parts));
            if (! $server instanceof Server) {
                return $this->update($this->card('not_found', 'warning'));
            }
            if ($parts[0] === 'p' && in_array($parts[1] ?? '', ['start', 'restart', 'stop'], true)) {
                $refused = $this->sendPower($user, $server, $parts[1]);
                if ($refused !== null) {
                    return $this->reply($refused);
                }
            }

            return $this->update($this->status($server, $user));
        }

        $name = (string) ($interaction['data']['name'] ?? '');
        if ($name === 'servers') {
            return $this->reply($this->servers($user));
        }

        $server = $this->server($user, (string) $this->option($interaction, 'server'));
        if (! $server instanceof Server) {
            return $this->reply($this->card('not_found', 'warning'));
        }

        if (in_array($name, ['start', 'restart', 'stop'], true)) {
            $refused = $this->sendPower($user, $server, $name);

            return $this->reply($refused ?? $this->card('sent_'.$name, $name === 'stop' ? 'info' : 'success', [], ['name' => $server->name, 'user' => $user->username]));
        }

        return $this->reply($this->status($server, $user));
    }

    /** @return array<string, mixed>|null a card saying why it was refused, or null when it was sent */
    private function sendPower(User $user, Server $server, string $signal): ?array
    {
        if (! $user->can('control.'.$signal, $server)) {
            return $this->card('no_right', 'warning', [], ['name' => $server->name]);
        }
        if ($server->status !== null) {
            return $this->card('unavailable', 'warning', [], ['name' => $server->name]);
        }

        try {
            $this->power->send($server, $signal);
        } catch (Throwable) {
            return $this->card('node_down', 'danger', [], ['name' => $server->name]);
        }

        Activity::event('server:power.'.$signal)->actor($user)->subject($server)->property('source', 'discord')->log();

        return null;
    }

    /** @return array<string, mixed> */
    private function servers(User $user): array
    {
        $servers = $user->accessibleServers()->orderBy('servers.name')->limit(25)->get();
        $started = microtime(true);
        $lines = [];
        foreach ($servers as $server) {
            $live = microtime(true) - $started < self::LIST_BUDGET_SECONDS ? $this->read($server) : null;
            $state = $this->state($server, $live);
            $lines[] = (self::ICONS[$state] ?? '⚪').' **'.$this->clean($server->name).'** · '.$this->word($state);
        }

        return DiscordBot::card($this->text('servers.title'), $lines ?: [$this->text('servers.body')], 'info');
    }

    /** @return array<string, mixed> */
    private function status(Server $server, User $user): array
    {
        $server->loadMissing('allocation');
        $live = $this->read($server);
        $state = $this->state($server, $live);

        $lines = [(self::ICONS[$state] ?? '⚪').' '.$this->word($state)];
        $lines[] = '**'.$this->word('address').'** · `'.($server->allocation ? $server->allocation->alias.':'.$server->allocation->port : '?').'`';
        if ($live !== null && $state === 'running') {
            $memory = $this->size($live->memoryBytes).($server->memory > 0 ? ' / '.$this->size($server->memory * 1048576) : '');
            $lines[] = '**CPU** · '.round((float) $live->cpuAbsolute, 1).' %   **'.$this->word('memory').'** · '.$memory;
            $lines[] = '**'.$this->word('uptime').'** · '.$this->uptime($live->uptime);
        }
        if ($live !== null) {
            $lines[] = '**'.$this->word('disk').'** · '.$this->size($live->diskBytes);
        }

        $off = $state === 'offline';
        $usable = $server->status === null;
        $buttons = [
            DiscordBot::button($this->word('start'), 'p:start:'.$server->uuidShort, 3, ! $usable || ! $off || ! $user->can('control.start', $server)),
            DiscordBot::button($this->word('restart'), 'p:restart:'.$server->uuidShort, 1, ! $usable || $off || ! $user->can('control.restart', $server)),
            DiscordBot::button($this->word('stop'), 'p:stop:'.$server->uuidShort, 4, ! $usable || $off || ! $user->can('control.stop', $server)),
            DiscordBot::button($this->word('refresh'), 's:'.$server->uuidShort),
        ];
        $open = DiscordBot::link($this->word('open'), mb_rtrim((string) config('app.url'), '/').'/server/'.$server->uuidShort);
        if ($open !== null) {
            $buttons[] = $open;
        }

        return DiscordBot::card($this->clean($server->name), $lines, ['running' => 'success', 'offline' => 'danger', 'suspended' => 'warning'][$state] ?? 'info', $buttons);
    }

    private function read(Server $server): ?ServerState
    {
        if ($server->isSuspended()) {
            return null;
        }

        try {
            return $this->states->read($server);
        } catch (Throwable) {
            return null;
        }
    }

    private function state(Server $server, ?ServerState $live): string
    {
        if ($server->isSuspended()) {
            return 'suspended';
        }
        $state = $live->state ?? 'unknown';
        $state = $state === 'stopped' ? 'offline' : $state;

        return isset(self::ICONS[$state]) ? $state : 'unknown';
    }

    /** @return list<array{name: string, value: string}> */
    private function choices(User $user, string $typed): array
    {
        $typed = mb_strtolower(mb_trim($typed));

        return $user->accessibleServers()
            ->when($typed !== '', fn (Builder $query) => $query->whereRaw('LOWER(servers.name) LIKE ?', ['%'.addcslashes($typed, '%_\\').'%']))
            ->orderBy('servers.name')->limit(25)->get()
            ->map(fn (Server $server): array => ['name' => mb_substr($server->name, 0, 100), 'value' => $server->uuidShort])
            ->values()->all();
    }

    /** The server chosen in the list (its short id), or typed by its name. */
    private function server(User $user, string $value): ?Server
    {
        $value = mb_trim($value);
        if ($value === '') {
            return null;
        }

        return $user->accessibleServers()
            ->where(fn (Builder $query) => $query->where('servers.uuidShort', $value)->orWhereRaw('LOWER(servers.name) = ?', [mb_strtolower($value)]))
            ->first();
    }

    /** @param array<string, mixed> $interaction */
    private function focused(array $interaction): string
    {
        foreach ((array) ($interaction['data']['options'] ?? []) as $option) {
            if (! empty($option['focused'])) {
                return (string) ($option['value'] ?? '');
            }
        }

        return '';
    }

    /** @param array<string, mixed> $interaction */
    private function option(array $interaction, string $name): ?string
    {
        foreach ((array) ($interaction['data']['options'] ?? []) as $option) {
            if (($option['name'] ?? '') === $name) {
                return (string) ($option['value'] ?? '');
            }
        }

        return null;
    }

    /**
     * @param  list<array<string, mixed>>  $buttons
     * @param  array<string, string>  $vars
     * @return array<string, mixed>
     */
    private function card(string $key, string $kind, array $buttons = [], array $vars = []): array
    {
        $vars = array_map(fn (string $value): string => $this->clean($value), $vars);

        return DiscordBot::card($this->text($key.'.title', $vars), [$this->text($key.'.body', $vars)], $kind, $buttons);
    }

    /** @param array<string, string> $vars */
    private function text(string $key, array $vars = []): string
    {
        return (string) trans('ext-mi-support::messages.bot.'.$key, $vars, $this->locale);
    }

    private function word(string $key): string
    {
        return $this->text('words.'.$key);
    }

    /** A name written by a person can hold Discord formatting: it is shown as it is. */
    private function clean(string $text): string
    {
        return mb_substr(preg_replace('/([\\\\*_~`|>#\[\]()-])/u', '\\\\$1', $text) ?? $text, 0, 100);
    }

    /**
     * @param  array<string, mixed>  $card
     * @return array<string, mixed>
     */
    private function reply(array $card): array
    {
        return ['type' => 4, 'data' => ['flags' => DiscordBot::FLAG_COMPONENTS | DiscordBot::FLAG_EPHEMERAL, 'components' => [$card], 'allowed_mentions' => ['parse' => []]]];
    }

    /**
     * @param  array<string, mixed>  $card
     * @return array<string, mixed>
     */
    private function update(array $card): array
    {
        return ['type' => 7, 'data' => ['flags' => DiscordBot::FLAG_COMPONENTS, 'components' => [$card], 'allowed_mentions' => ['parse' => []]]];
    }

    private function size(int $bytes): string
    {
        return $bytes >= 1073741824 ? round($bytes / 1073741824, 1).' GiB' : round($bytes / 1048576).' MiB';
    }

    private function uptime(int $ms): string
    {
        $minutes = intdiv($ms, 60000);
        $hours = intdiv($minutes, 60);
        if ($minutes < 60) {
            return max(1, $minutes).' min';
        }

        return $hours < 48 ? $hours.' h '.($minutes % 60).' min' : intdiv($hours, 24).($this->locale === 'fr' ? ' j ' : ' d ').($hours % 24).' h';
    }
}
