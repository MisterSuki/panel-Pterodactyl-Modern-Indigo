<?php

declare(strict_types=1);

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Pterodactyl\Facades\Extensions;

/**
 * Carries the settings of the 1.x shop (kept as "shop:..." in the settings of the panel) over to the settings of the
 * extension, once: a setting the extension already has is never replaced. The keys of the payment providers were kept
 * encrypted with the key of the panel, which a move to 2.0 keeps, so they are read back and stored as secrets again.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        $settings = Extensions::settings('mi-shop');
        $existing = $settings->all();

        foreach (DB::table('settings')->where('key', 'like', 'shop:%')->get(['key', 'value']) as $row) {
            $key = str_replace(':', '_', substr((string) $row->key, 5));
            if ($key === '' || array_key_exists($key, $existing) || $row->value === null || $row->value === '') {
                continue;
            }

            $value = (string) $row->value;
            if (in_array($key, ['stripe_secret', 'stripe_webhook_secret', 'paypal_secret', 'sumup_api_key'], true)) {
                try {
                    $settings->setSecret($key, Crypt::decryptString($value));
                } catch (DecryptException) {
                    // A key that cannot be read any more is left out: it is typed again on the settings page.
                }

                continue;
            }

            $settings->set($key, $this->value($key, $value));
        }
    }

    /**
     * A 1.x value, kept as text, in the shape the extension keeps it in. The migration does not use the classes of the
     * extension: the panel runs it before it loads them.
     */
    private function value(string $key, string $value): mixed
    {
        if (in_array($key, ['enabled', 'stripe_enabled', 'paypal_enabled', 'sumup_enabled', 'paypal_sandbox', 'res_enabled', 'res_custom_enabled'], true)) {
            return $value === '1';
        }
        if (in_array($key, ['min_topup', 'max_topup'], true)) {
            return round(((int) $value) / 100, 2);
        }
        if (in_array($key, ['res_custom_eggs', 'res_custom_locations'], true)) {
            return array_values(array_filter(array_map(intval(...), explode(',', $value))));
        }
        if (str_starts_with($key, 'res_') && is_numeric($value)) {
            return (int) $value;
        }

        return $value;
    }

    public function down(): void
    {
        // The settings stay: they belong to the extension, which removes them with itself.
    }
};
