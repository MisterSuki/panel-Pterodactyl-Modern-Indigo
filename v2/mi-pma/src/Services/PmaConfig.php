<?php

declare(strict_types=1);

namespace ModernIndigo\Pma\Services;

use Dotenv\Dotenv;
use Throwable;

/**
 * Where phpMyAdmin is, and the secret its sign-in script shares with the panel. The installer of the theme writes
 * them in the .env of the panel (PHPMYADMIN_URL and PHPMYADMIN_SECRET), as on 1.x. Pterodactyl 2 has no configuration
 * key for them, and env() reads nothing once the configuration is cached, so the .env file itself is read.
 */
class PmaConfig
{
    /** @var array<string, string|null>|null */
    private ?array $values = null;

    public function __construct(private readonly ?string $envFile = null) {}

    /** The address phpMyAdmin is served at, or null when it is not set up. */
    public function url(): ?string
    {
        $value = $this->read('PHPMYADMIN_URL');

        return is_string($value) && preg_match('#^https?://#', trim($value)) === 1 ? rtrim(trim($value), '/') : null;
    }

    /** The secret shared with the sign-in script of phpMyAdmin. */
    public function secret(): ?string
    {
        $value = $this->read('PHPMYADMIN_SECRET');

        return is_string($value) && strlen($value) >= 16 ? $value : null;
    }

    /** The button is only offered when both the address and the secret are known. */
    public function enabled(): bool
    {
        return $this->url() !== null && $this->secret() !== null;
    }

    private function read(string $key): ?string
    {
        if ($this->values === null) {
            $this->values = [];
            $file = $this->envFile ?? base_path('.env');
            try {
                if (is_file($file) && is_readable($file)) {
                    $this->values = Dotenv::parse((string) file_get_contents($file));
                }
            } catch (Throwable) {
                $this->values = [];
            }
        }
        $value = $this->values[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}
