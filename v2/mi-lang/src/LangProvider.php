<?php

declare(strict_types=1);

namespace ModernIndigo\Lang;

use Illuminate\Contracts\Http\Kernel as HttpKernelContract;
use Illuminate\Foundation\Http\Kernel as HttpKernel;
use ModernIndigo\Lang\Http\Middleware\ServeGroupedLocales;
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

        // Without it, the extensions show their keys in any language but English (see the middleware).
        if ($this->app->bound(HttpKernelContract::class)) {
            $kernel = $this->app->make(HttpKernelContract::class);
            if ($kernel instanceof HttpKernel && ! $kernel->hasMiddleware(ServeGroupedLocales::class)) {
                $kernel->prependMiddleware(ServeGroupedLocales::class);
            }
        }
    }
}
