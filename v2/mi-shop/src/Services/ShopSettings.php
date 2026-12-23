<?php

declare(strict_types=1);

namespace ModernIndigo\Shop\Services;

use Pterodactyl\Facades\Extensions;
use Pterodactyl\Services\Extensions\ExtensionSettings;

/**
 * The settings of the shop, kept with the extension. The general ones and the keys of the payment providers are set on
 * the settings form the panel draws for the extension (Admin > Extensions), where the keys are stored encrypted and never
 * shown again; the prices of the resources and the custom servers have their own page (Admin > Ressources et sur mesure).
 */
class ShopSettings
{
    public const PROVIDERS = ['stripe', 'paypal', 'sumup'];

    /** The settings that are secrets. */
    public const SECRETS = ['stripe_secret', 'stripe_webhook_secret', 'paypal_secret', 'sumup_api_key'];

    /**
     * The resources a client can add to a server, each with the field it maps to on the server, the size of one unit and
     * the bounds offered by default when building a custom server.
     */
    public const RESOURCES = [
        'ram' => ['field' => 'memory', 'unit' => 1024, 'cmin' => 1, 'cmax' => 32],
        'disk' => ['field' => 'disk', 'unit' => 1024, 'cmin' => 1, 'cmax' => 500],
        'cpu' => ['field' => 'cpu', 'unit' => 100, 'cmin' => 1, 'cmax' => 8],
        'database' => ['field' => 'database_limit', 'unit' => 1, 'cmin' => 0, 'cmax' => 20],
        'backup' => ['field' => 'backup_limit', 'unit' => 1, 'cmin' => 0, 'cmax' => 50],
        'port' => ['field' => 'allocation_limit', 'unit' => 1, 'cmin' => 0, 'cmax' => 20],
    ];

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

    public function has(string $key): bool
    {
        return $this->get($key) !== null;
    }

    public function enabled(): bool
    {
        return (bool) $this->get('enabled', false);
    }

    /** The currency of every price, as an ISO 4217 code. */
    public function currency(): string
    {
        $currency = mb_strtoupper((string) $this->get('currency', 'EUR'));

        return preg_match('/^[A-Z]{3}$/', $currency) === 1 ? $currency : 'EUR';
    }

    /** The smallest amount of credit that can be bought at once, in cents. */
    public function minTopup(): int
    {
        return max(ShopService::MIN_PAYMENT, (int) round(((float) $this->get('min_topup', 5)) * 100));
    }

    /** The biggest amount of credit that can be bought at once, in cents. */
    public function maxTopup(): int
    {
        return max($this->minTopup(), (int) round(((float) $this->get('max_topup', 500)) * 100));
    }

    /** Whether the person who runs the panel switched a provider on. */
    public function providerSwitchedOn(string $code): bool
    {
        return (bool) $this->get($code.'_enabled', false);
    }

    /** Whether clients may change the resources of their servers (and be billed monthly for them). */
    public function resourceBillingEnabled(): bool
    {
        return (bool) $this->get('res_enabled', false);
    }

    /** The price of one unit of a resource, in cents (0 means it cannot be added). */
    public function resourcePrice(string $key): int
    {
        return max(0, (int) $this->get('res_'.$key.'_price', 0));
    }

    /** The most units of a resource a client may add on top of the offer (0 means none). */
    public function resourceMax(string $key): int
    {
        return max(0, (int) $this->get('res_'.$key.'_max', 0));
    }

    /** How many days a client has to pay an invoice before their servers are suspended. */
    public function invoiceDueDays(): int
    {
        return max(1, (int) $this->get('res_due_days', 7));
    }

    /** Whether clients may build their own server from the resources, at the per-unit prices. */
    public function customEnabled(): bool
    {
        return (bool) $this->get('res_custom_enabled', false);
    }

    /** The fewest units of a resource a client may pick when building a custom server. */
    public function customMin(string $key): int
    {
        return max(0, (int) $this->get('res_'.$key.'_cmin', self::RESOURCES[$key]['cmin'] ?? 0));
    }

    /** The most units of a resource a client may pick; 0 (never set) falls back to a sensible cap. */
    public function customMax(string $key): int
    {
        $value = (int) $this->get('res_'.$key.'_cmax', 0);
        if ($value <= 0) {
            $value = (int) (self::RESOURCES[$key]['cmax'] ?? 0);
        }

        return max($this->customMin($key), $value);
    }

    /** @return list<int> the eggs a client may choose for a custom server */
    public function customEggIds(): array
    {
        return $this->ids('res_custom_eggs');
    }

    /** @return list<int> the locations a client may choose; empty lets the panel pick one */
    public function customLocationIds(): array
    {
        return $this->ids('res_custom_locations');
    }

    /** How many custom servers one client may have (0 means no limit). */
    public function customMaxPerUser(): int
    {
        return max(0, (int) $this->get('res_custom_max_per_user', 0));
    }

    /** @return list<int> */
    private function ids(string $key): array
    {
        $value = $this->get($key, []);
        $list = is_array($value) ? $value : explode(',', (string) $value);

        return array_values(array_unique(array_filter(array_map(fn ($id): int => (int) $id, $list))));
    }

    private function store(): ExtensionSettings
    {
        return $this->store ??= Extensions::settings('mi-shop');
    }
}
