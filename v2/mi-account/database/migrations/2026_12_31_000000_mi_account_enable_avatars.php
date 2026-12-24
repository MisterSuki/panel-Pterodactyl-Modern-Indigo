<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Modern Indigo 1.x let everybody put a profile picture on their account; Pterodactyl 2.0 has its own, switched off
 * until Admin > Settings > "User Avatars" is turned on. This turns it on once, as on 1.x, unless the administrator
 * already chose (the setting is saved, or PTERODACTYL_CLIENT_AVATARS_ENABLED is in the .env file). Turned off later,
 * it stays off: a migration runs only once.
 */
return new class extends Migration
{
    private const string KEY = 'settings::pterodactyl:client_features:avatars:enabled';

    public function up(): void
    {
        if (! Schema::hasTable('settings') || DB::table('settings')->where('key', self::KEY)->exists()) {
            return;
        }
        if (is_readable(base_path('.env'))) {
            foreach (file(base_path('.env'), FILE_IGNORE_NEW_LINES) ?: [] as $line) {
                if (preg_match('/^\s*PTERODACTYL_CLIENT_AVATARS_ENABLED\s*=/', $line) === 1) {
                    return;
                }
            }
        }

        DB::table('settings')->insert(['key' => self::KEY, 'value' => 'true']);
    }

    public function down(): void {}
};
