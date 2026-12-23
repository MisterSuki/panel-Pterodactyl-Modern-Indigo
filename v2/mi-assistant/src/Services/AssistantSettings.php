<?php

declare(strict_types=1);

namespace ModernIndigo\Assistant\Services;

use Pterodactyl\Facades\Extensions;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Extensions\ExtensionSettings;

/**
 * The settings of the AI assistant (Admin > Extensions > Assistant IA): on or off, the Groq key (stored encrypted by
 * the panel), the model, who may use it and how many questions a day.
 */
class AssistantSettings
{
    public const string DEFAULT_MODEL = 'openai/gpt-oss-120b';

    /** Models of Groq that answer well about servers (the administration may type another one). */
    public const array SUGGESTED_MODELS = ['openai/gpt-oss-120b', 'llama-3.3-70b-versatile', 'moonshotai/kimi-k2-instruct', 'openai/gpt-oss-20b'];

    private ?ExtensionSettings $store = null;

    public function enabled(): bool
    {
        return (bool) $this->store()->get('enabled', false);
    }

    public function key(): ?string
    {
        $key = trim((string) $this->store()->get('groq_key', ''));

        return $key !== '' ? $key : null;
    }

    public function model(): string
    {
        $model = trim((string) $this->store()->get('model', ''));

        return $model !== '' && preg_match('/^[A-Za-z0-9._:\/-]{1,120}$/', $model) === 1 ? $model : self::DEFAULT_MODEL;
    }

    /** "all" (everyone who sees the console of a server) or "staff" (the administrators only). */
    public function audience(): string
    {
        return $this->store()->get('audience') === 'staff' ? 'staff' : 'all';
    }

    /** Questions a person may ask in a day (0 = no limit). */
    public function daily(): int
    {
        return max(0, min(10000, (int) $this->store()->get('daily', 40)));
    }

    public function ready(): bool
    {
        return $this->enabled() && $this->key() !== null;
    }

    public function allows(User $user): bool
    {
        return $this->ready() && ($this->audience() === 'all' || $user->root_admin);
    }

    private function store(): ExtensionSettings
    {
        return $this->store ??= Extensions::settings('mi-assistant');
    }
}
