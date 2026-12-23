<?php

declare(strict_types=1);

namespace ModernIndigo\Pma\Http\Controllers;

use Illuminate\Http\JsonResponse;
use ModernIndigo\Pma\Services\PmaConfig;

/** On the Database Hosts page of the administration: whether phpMyAdmin is linked, and how to install it. */
class AdminController
{
    public function __construct(private readonly PmaConfig $config) {}

    public function __invoke(): JsonResponse
    {
        return new JsonResponse([
            'enabled' => $this->config->enabled(),
            'url' => $this->config->url(),
            'secret_set' => $this->config->secret() !== null,
            'command' => 'bash <(curl -fsSL https://raw.githubusercontent.com/MisterSuki/panel-Pterodactyl-Modern-Indigo/main/install.sh) --phpmyadmin',
        ]);
    }
}
