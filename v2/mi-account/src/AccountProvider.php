<?php

declare(strict_types=1);

namespace ModernIndigo\Account;

use ModernIndigo\Account\Services\Impersonation;
use ModernIndigo\Account\Services\Passkeys;
use ModernIndigo\Account\Services\Staff;
use ModernIndigo\Account\Services\Presence;
use Pterodactyl\Extensions\ExtensionProvider;
use Pterodactyl\Services\Extensions\ExtensionSettingDefinition as Setting;
use Pterodactyl\Services\Extensions\ExtensionSettingsDefinition;

/**
 * The account of Modern Indigo on Pterodactyl 2: passkeys, registration, an administrator signed in as a user, and
 * who is on the panel right now.
 */
class AccountProvider extends ExtensionProvider
{
    public function register(): void
    {
        $this->app->singleton(Passkeys::class);
        $this->app->singleton(Presence::class);
        $this->app->singleton(Impersonation::class);
        $this->app->singleton(Staff::class);
    }

    public function boot(): void
    {
        // /api/client/extensions/mi-account and /api/admin/extensions/mi-account
        $this->registerApiRoutes();
        // /passkey/options, /passkey/login and /register
        $this->registerRootRoutes($this->extensionPath('routes', 'passkey.php'), 'passkey');
        $this->registerRootRoutes($this->extensionPath('routes', 'register.php'), 'register');

        $this->registerSettings(new ExtensionSettingsDefinition($this->settings(), [
            Setting::make('registration', 'registration', false, ['nullable', 'boolean'])->field('toggle')
                ->label('Registration')->help('Shows "Create an account" on the login page: anyone can make an account.')
                ->frontend()->frontendType('boolean')->public(),
            Setting::make('passkeys', 'passkeys', true, ['nullable', 'boolean'])->field('toggle')
                ->label('Passkeys')->help('Signing in with Face ID, Touch ID, Windows Hello, a phone or a security key (HTTPS only).')
                ->frontend()->frontendType('boolean')->public(),
        ]));
    }
}
