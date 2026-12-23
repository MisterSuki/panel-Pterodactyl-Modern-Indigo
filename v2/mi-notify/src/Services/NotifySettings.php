<?php

declare(strict_types=1);

namespace ModernIndigo\Notify\Services;

use Pterodactyl\Facades\Extensions;
use Pterodactyl\Services\Extensions\ExtensionSettings;

/** The settings of the extension: the status page and the keys of the phone notifications. */
class NotifySettings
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

    public function setSecret(string $key, string $value): void
    {
        $this->store()->setSecret($key, $value);
    }

    private function store(): ExtensionSettings
    {
        return $this->store ??= Extensions::settings('mi-notify');
    }
}
