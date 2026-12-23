<?php

declare(strict_types=1);

namespace ModernIndigo\Lang;

use Pterodactyl\Extensions\ExtensionProvider;

/**
 * The panel in French, as on 1.x. Pterodactyl 2 writes its pages in English: the client of this extension swaps the
 * texts of the page for their translation, and this provider lets each person choose their language.
 */
class LangProvider extends ExtensionProvider
{
    public function boot(): void
    {
        // /api/client/extensions/mi-lang/language
        $this->registerApiRoutes();
    }
}
