<?php

declare(strict_types=1);

namespace ModernIndigo\Admin;

use Pterodactyl\Extensions\ExtensionProvider;

/**
 * The overview of the administration as on 1.x: updating the theme and the panel with one button, and the figures of
 * the panel. Its pages are drawn in the slots of the panel's own overview.
 */
class AdminProvider extends ExtensionProvider
{
    public function boot(): void
    {
        // /api/admin/extensions/mi-admin/...
        $this->registerApiRoutes();
    }
}
