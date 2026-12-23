<?php

declare(strict_types=1);

namespace ModernIndigo\Web\Services;

use Pterodactyl\Facades\Extensions;
use Pterodactyl\Services\Extensions\ExtensionSettings;

/**
 * The settings of the extension: the rules of the subdomains, the websites and the mail. They are set from its admin
 * pages (Hébergement > Domaines, Sites web, E-mails).
 */
class WebSettings
{
    private ?ExtensionSettings $store = null;

    public function get(string $key, mixed $default = null): mixed
    {
        $value = $this->store()->get($key);

        return $value === null || $value === '' ? $default : $value;
    }

    public function set(string $key, mixed $value): void
    {
        $this->store()->set($key, $value);
    }

    public function bool(string $key, bool $default = false): bool
    {
        $value = $this->get($key);
        if ($value === null) {
            return $default;
        }

        return is_bool($value) ? $value : in_array(mb_strtolower((string) $value), ['1', 'true', 'on', 'yes'], true);
    }

    public function int(string $key, int $default, int $min, int $max): int
    {
        $value = $this->get($key);

        return max($min, min($max, is_numeric($value) ? (int) $value : $default));
    }

    private function store(): ExtensionSettings
    {
        return $this->store ??= Extensions::settings('mi-web');
    }
}
