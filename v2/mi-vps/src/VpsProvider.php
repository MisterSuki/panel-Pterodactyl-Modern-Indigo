<?php

declare(strict_types=1);

namespace ModernIndigo\Vps;

use Pterodactyl\Extensions\ExtensionProvider;

/**
 * The VPS of Modern Indigo on Pterodactyl 2: the Proxmox machines of the clients (made from a template, with their own
 * address, power, console, history and sub-users) and the eggs of the Mini VPS.
 */
class VpsProvider extends ExtensionProvider
{
    public function boot(): void
    {
        $this->loadExtensionTranslations();

        // /api/client/extensions/mi-vps and /api/admin/extensions/mi-vps
        $this->registerApiRoutes();
    }
}
