<?php

declare(strict_types=1);

namespace ModernIndigo\Shop;

use Illuminate\Console\Scheduling\Schedule;
use ModernIndigo\Shop\Console\ExpireCommand;
use ModernIndigo\Shop\Console\InvoiceCommand;
use ModernIndigo\Shop\Services\ShopSettings;
use Pterodactyl\Extensions\ExtensionProvider;
use Pterodactyl\Services\Extensions\ExtensionSettingDefinition as Setting;
use Pterodactyl\Services\Extensions\ExtensionSettingsDefinition;

/**
 * The shop of Modern Indigo on Pterodactyl 2: offers bought with a credit, the credit added through Stripe, PayPal or
 * SumUp, the servers made and suspended by themselves, and the resources a client adds to a server, billed monthly.
 */
class ShopProvider extends ExtensionProvider
{
    public function register(): void
    {
        $this->app->singleton(ShopSettings::class);
    }

    public function boot(): void
    {
        $this->loadExtensionTranslations();

        // /api/client/extensions/mi-shop, /api/client/servers/{server}/extensions/mi-shop, /api/admin/extensions/mi-shop
        $this->registerApiRoutes();
        // /shop/return/{provider} and /shop/webhooks/{provider}
        $this->registerRootRoutes($this->extensionPath('routes', 'root.php'), 'shop');

        $this->registerCommands([ExpireCommand::class, InvoiceCommand::class]);
        $this->registerSchedule(function (Schedule $schedule): void {
            $schedule->command('mi-shop:expire')->everyFifteenMinutes()->withoutOverlapping();
            $schedule->command('mi-shop:invoice --suspend')->hourly()->withoutOverlapping();
        });

        $general = 'General';
        $this->registerSettings(new ExtensionSettingsDefinition($this->settings(), [
            Setting::make('enabled', 'enabled', false, ['nullable', 'boolean'])->field('toggle')->tab($general)
                ->label('Shop open')->help('People can buy offers and add credit.'),
            Setting::make('currency', 'currency', 'EUR', ['nullable', 'string', 'size:3'])->tab($general)
                ->label('Currency')->help('ISO 4217 code: EUR, USD, CHF...'),
            Setting::make('min_topup', 'min_topup', 5, ['nullable', 'numeric', 'min:0.5', 'max:100000'])->field('number')->tab($general)
                ->label('Smallest credit purchase'),
            Setting::make('max_topup', 'max_topup', 500, ['nullable', 'numeric', 'min:0.5', 'max:100000'])->field('number')->tab($general)
                ->label('Largest credit purchase'),

            Setting::make('stripe_enabled', 'stripe_enabled', false, ['nullable', 'boolean'])->field('toggle')->tab('Stripe')->label('Stripe on'),
            Setting::make('stripe_secret', 'stripe_secret', '', ['nullable', 'string', 'max:255'])->field('password')->tab('Stripe')
                ->label('Secret key')->help('sk_live_... or sk_test_..., from the Stripe dashboard (Developers > API keys).'),
            Setting::make('stripe_webhook_secret', 'stripe_webhook_secret', '', ['nullable', 'string', 'max:255'])->field('password')->tab('Stripe')
                ->label('Webhook signing secret')->help('whsec_..., for an endpoint at https://<your panel>/shop/webhooks/stripe with the events checkout.session.completed and checkout.session.async_payment_succeeded.'),

            Setting::make('paypal_enabled', 'paypal_enabled', false, ['nullable', 'boolean'])->field('toggle')->tab('PayPal')->label('PayPal on'),
            Setting::make('paypal_client_id', 'paypal_client_id', '', ['nullable', 'string', 'max:255'])->tab('PayPal')->label('Client ID'),
            Setting::make('paypal_secret', 'paypal_secret', '', ['nullable', 'string', 'max:255'])->field('password')->tab('PayPal')->label('Secret'),
            Setting::make('paypal_sandbox', 'paypal_sandbox', false, ['nullable', 'boolean'])->field('toggle')->tab('PayPal')
                ->label('Sandbox')->help('Test payments only, with a sandbox app of developer.paypal.com.'),

            Setting::make('sumup_enabled', 'sumup_enabled', false, ['nullable', 'boolean'])->field('toggle')->tab('SumUp')->label('SumUp on'),
            Setting::make('sumup_api_key', 'sumup_api_key', '', ['nullable', 'string', 'max:255'])->field('password')->tab('SumUp')->label('API key'),
            Setting::make('sumup_merchant_code', 'sumup_merchant_code', '', ['nullable', 'string', 'max:64'])->tab('SumUp')
                ->label('Merchant code')->help('Optional webhook: https://<your panel>/shop/webhooks/sumup'),
        ]));
    }
}
