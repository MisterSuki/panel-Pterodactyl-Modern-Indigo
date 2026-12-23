<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Pterodactyl\Facades\Extensions;

/**
 * Takes the "registration" switch of Modern Indigo 1.x, kept by its settings page under
 * "settings::pterodactyl:auth:registration" (or APP_REGISTRATION in the .env file). A setting already set on the
 * extension is never replaced. Self-contained: it runs before the classes of the extension are loaded.
 */
return new class extends Migration
{
    public function up(): void
    {
        $store = Extensions::settings('mi-account');
        $current = $store->get('registration');
        if ($current !== null && $current !== '') {
            return;
        }

        $value = null;
        if (Schema::hasTable('settings')) {
            $rows = DB::table('settings')->whereIn('key', ['settings::pterodactyl:auth:registration', 'pterodactyl:auth:registration'])->pluck('value', 'key');
            $value = $rows['settings::pterodactyl:auth:registration'] ?? $rows['pterodactyl:auth:registration'] ?? null;
        }
        if ($value === null && is_readable(base_path('.env'))) {
            foreach (file(base_path('.env'), FILE_IGNORE_NEW_LINES) ?: [] as $line) {
                if (preg_match('/^\s*APP_REGISTRATION\s*=\s*"?\'?([^"\']*)/', $line, $m) === 1) {
                    $value = trim($m[1]);
                }
            }
        }
        if ($value !== null && $value !== '') {
            $store->set('registration', in_array(mb_strtolower((string) $value), ['1', 'true', 'on', 'yes'], true));
        }
    }

    public function down(): void {}
};
