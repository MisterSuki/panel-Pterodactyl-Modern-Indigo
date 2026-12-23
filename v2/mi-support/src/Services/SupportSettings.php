<?php

declare(strict_types=1);

namespace ModernIndigo\Support\Services;

use Pterodactyl\Facades\Extensions;
use Pterodactyl\Services\Extensions\ExtensionSettings;

/**
 * The settings of the extension, set on its settings form (Admin > Extensions): signing in with Discord, and the bot.
 * The secrets are stored encrypted by the panel and never shown again.
 */
class SupportSettings
{
    private ?ExtensionSettings $store = null;

    public function get(string $key, mixed $default = null): mixed
    {
        $value = $this->store()->get($key);

        return $value === null || $value === '' ? $default : $value;
    }

    public function clientId(): string
    {
        return (string) $this->get('client_id', '');
    }

    public function clientSecret(): string
    {
        return (string) $this->get('client_secret', '');
    }

    /** Signing in with Discord: switched on, with the keys of the Discord application. */
    public function loginEnabled(): bool
    {
        return (bool) $this->get('login_enabled', false) && $this->clientId() !== '' && $this->clientSecret() !== '';
    }

    /** Whether someone who signs in with Discord without an account gets one. */
    public function registerEnabled(): bool
    {
        return (bool) $this->get('login_register', false);
    }

    public function botApplicationId(): string
    {
        return (string) ($this->get('bot_application_id') ?: $this->clientId());
    }

    public function botPublicKey(): string
    {
        return mb_strtolower((string) $this->get('bot_public_key', ''));
    }

    public function botToken(): ?string
    {
        $token = (string) $this->get('bot_token', '');

        return $token === '' ? null : $token;
    }

    public function notifyTickets(): bool
    {
        return (bool) $this->get('notify_tickets', true);
    }

    private function store(): ExtensionSettings
    {
        return $this->store ??= Extensions::settings('mi-support');
    }
}
