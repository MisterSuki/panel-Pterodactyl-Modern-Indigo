<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Pterodactyl\Facades\Extensions;

/**
 * Takes the Discord settings of Modern Indigo 1.x (sign in with Discord, and the bot) into the settings of the
 * extension. A setting already set on the extension is never replaced. Self-contained: it runs before the classes of
 * the extension are loaded.
 */
return new class extends Migration
{
    private const MAP = [
        'pterodactyl:auth:discord:enabled' => ['login_enabled', 'bool', false],
        'pterodactyl:auth:discord:client_id' => ['client_id', 'string', false],
        'pterodactyl:auth:discord:client_secret' => ['client_secret', 'string', true],
        'pterodactyl:auth:registration' => ['login_register', 'bool', false],
        'discord_bot:application_id' => ['bot_application_id', 'string', false],
        'discord_bot:public_key' => ['bot_public_key', 'string', false],
        'discord_bot:token' => ['bot_token', 'string', true],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        $store = Extensions::settings('mi-support');
        $rows = DB::table('settings')->whereIn('key', array_keys(self::MAP))->pluck('value', 'key');

        foreach (self::MAP as $old => [$key, $type, $secret]) {
            $value = $rows[$old] ?? null;
            if ($value === null || $value === '' || $store->get($key) !== null) {
                continue;
            }
            if ($secret) {
                try {
                    $value = Crypt::decryptString((string) $value);
                } catch (Throwable) {
                    continue;
                }
                $store->setSecret($key, $value);

                continue;
            }
            $store->set($key, $type === 'bool' ? in_array(mb_strtolower((string) $value), ['1', 'true', 'on', 'yes'], true) : (string) $value);
        }
    }

    public function down(): void {}
};
