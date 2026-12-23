<?php

declare(strict_types=1);

namespace ModernIndigo\Landing;

use Illuminate\Routing\Router;
use ModernIndigo\Landing\Http\Middleware\ShowLandingToGuests;
use ModernIndigo\Landing\Services\LandingContent;
use ModernIndigo\Landing\Services\LandingPage;
use Pterodactyl\Extensions\ExtensionProvider;

/**
 * The home page of Modern Indigo for visitors (Admin > Home page), and the panel as an app that can be installed (its
 * web app manifest), as on 1.x.
 */
class LandingProvider extends ExtensionProvider
{
    public function register(): void
    {
        $this->app->singleton(LandingContent::class, fn () => new LandingContent());
        $this->app->singleton(LandingPage::class);
    }

    public function boot(): void
    {
        $this->loadExtensionViews();
        $this->loadExtensionTranslations();

        // /api/admin/extensions/mi-landing
        $this->registerApiRoutes();
        // /welcome, and /extensions/mi-landing/manifest.webmanifest
        $this->registerRootRoutes($this->extensionPath('routes', 'welcome.php'), 'welcome');
        $this->registerWebRoutes($this->extensionPath('routes', 'web.php'));

        // A visitor who opens / sees the home page (after the session, so a signed-in person goes to the panel).
        $this->app->make(Router::class)->pushMiddlewareToGroup('web', ShowLandingToGuests::class);

        // The manifest of the panel as an app replaces the one of the panel (/favicons/manifest.json).
        $this->registerHeadTags([
            ['tag' => 'link', 'rel' => 'manifest', 'href' => '/extensions/mi-landing/manifest.webmanifest'],
            ['tag' => 'meta', 'name' => 'theme-color', 'content' => '#0a0a0a'],
        ]);
    }
}
