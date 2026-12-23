<?php

declare(strict_types=1);

namespace ModernIndigo\Support;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;
use ModernIndigo\Support\Http\Controllers\DiscordController;
use ModernIndigo\Support\Http\Controllers\DiscordInteractionController;
use ModernIndigo\Support\Services\SupportSettings;
use Pterodactyl\Extensions\ExtensionProvider;
use Pterodactyl\Services\Extensions\ExtensionSettingDefinition as Setting;
use Pterodactyl\Services\Extensions\ExtensionSettingsDefinition;

/**
 * Support and Discord for Modern Indigo on Pterodactyl 2: the tickets, signing in with Discord, and the Discord bot that
 * shows and drives the servers of the people and writes to them when the staff answers.
 */
class SupportProvider extends ExtensionProvider
{
    public function register(): void
    {
        $this->app->singleton(SupportSettings::class);
    }

    public function boot(): void
    {
        $this->loadExtensionTranslations();

        // /api/client/extensions/mi-support and /api/admin/extensions/mi-support
        $this->registerApiRoutes();
        // /discord/login, /discord/callback and /discord/interactions
        $this->registerRootRoutes($this->extensionPath('routes', 'root.php'), 'discord');
        // The addresses of 1.x (/auth/discord/redirect and /auth/discord/callback): the Discord application of a panel
        // moved from 1.x only knows this redirect, and Discord refuses any other. Matched before the fallback of the
        // login pages of the panel, which takes every other /auth address.
        Route::middleware(['web', 'throttle:extensions.root'])->prefix('auth/discord')->name('extensions.mi-support.legacy.')->group(function (): void {
            Route::get('/redirect', [DiscordController::class, 'redirect'])->name('redirect');
            Route::get('/callback', [DiscordController::class, 'callback'])->name('callback');
        });
        // The Interactions Endpoint URL of the bot on 1.x. Discord cannot carry the CSRF token: every call is checked
        // with the signature of Discord instead.
        Route::middleware(['web', 'throttle:extensions.root'])->withoutMiddleware(PreventRequestForgery::class)
            ->post('/api/discord/interactions', DiscordInteractionController::class)->name('extensions.mi-support.legacy.interactions');

        $login = 'Discord sign in';
        $bot = 'Discord bot';
        $this->registerSettings(new ExtensionSettingsDefinition($this->settings(), [
            Setting::make('login_enabled', 'login_enabled', false, ['nullable', 'boolean'])->field('toggle')->tab($login)
                ->label('Sign in with Discord')->help('Shows a "Discord" button on the login page and lets people link Discord from their account.')
                ->frontend()->frontendType('boolean')->public(),
            Setting::make('client_id', 'client_id', '', ['nullable', 'string', 'max:64'])->tab($login)
                ->label('Client ID')->help('From discord.com/developers > your application > OAuth2. Add the redirect https://<your panel>/auth/discord/callback there (the same as on 1.x).'),
            Setting::make('client_secret', 'client_secret', '', ['nullable', 'string', 'max:191'])->field('password')->tab($login)->label('Client secret'),
            Setting::make('login_register', 'login_register', false, ['nullable', 'boolean'])->field('toggle')->tab($login)
                ->label('Make an account on the first sign in')->help('Off: only people who already have an account (same verified email) can sign in with Discord.'),

            Setting::make('bot_application_id', 'bot_application_id', '', ['nullable', 'string', 'max:64'])->tab($bot)
                ->label('Application ID')->help('Empty: the Client ID above.'),
            Setting::make('bot_public_key', 'bot_public_key', '', ['nullable', 'string', 'size:64'])->tab($bot)
                ->label('Public key')->help('General Information > Public Key. Set the Interactions Endpoint URL to https://<your panel>/discord/interactions.'),
            Setting::make('bot_token', 'bot_token', '', ['nullable', 'string', 'max:191'])->field('password')->tab($bot)->label('Bot token'),
            Setting::make('notify_tickets', 'notify_tickets', true, ['nullable', 'boolean'])->field('toggle')->tab($bot)
                ->label('Private message when the staff answers a ticket'),
        ]));
    }
}
