<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Pterodactyl\Facades\Extensions;

/**
 * Takes again the "Sign in with Discord" settings of Modern Indigo 1.x, which the first import missed: 1.x kept them in
 * the settings of the panel under "settings::pterodactyl:auth:...", with the client secret encrypted by encrypt() (a
 * serialized value), or in the .env file (DISCORD_ENABLED, DISCORD_CLIENT_ID, DISCORD_CLIENT_SECRET). A client secret
 * imported in its serialized form ('s:32:"...";') is repaired. A setting already set on the extension is never
 * replaced otherwise. Self-contained: it runs before the classes of the extension are loaded.
 */
return new class extends Migration
{
    public function up(): void
    {
        $store = Extensions::settings('mi-support');

        // A secret imported as 's:32:"...";' by the first import.
        $current = $store->get('client_secret');
        if (is_string($current) && preg_match('/^s:\d+:".*";$/s', $current) === 1) {
            $value = @unserialize($current, ['allowed_classes' => false]);
            if (is_string($value)) {
                $store->setSecret('client_secret', $value);
            }
        }

        $old = $this->settings();
        $env = $this->env();
        $values = [
            'login_enabled' => $old['pterodactyl:auth:discord:enabled'] ?? $env['DISCORD_ENABLED'] ?? null,
            'client_id' => $old['pterodactyl:auth:discord:client_id'] ?? $env['DISCORD_CLIENT_ID'] ?? null,
            'login_register' => $old['pterodactyl:auth:registration'] ?? null,
        ];
        $secret = isset($old['pterodactyl:auth:discord:client_secret']) ? $this->decrypt($old['pterodactyl:auth:discord:client_secret']) : null;
        $secret ??= $env['DISCORD_CLIENT_SECRET'] ?? null;

        foreach ($values as $key => $value) {
            if ($value === null || $value === '' || ! $this->empty($store->get($key))) {
                continue;
            }
            $store->set($key, $key === 'client_id' ? (string) $value : in_array(mb_strtolower((string) $value), ['1', 'true', 'on', 'yes'], true));
        }
        if ($secret !== null && $secret !== '' && $this->empty($store->get('client_secret'))) {
            $store->setSecret('client_secret', $secret);
        }
    }

    public function down(): void {}

    /** @return array<string, string> the settings of 1.x, with or without the "settings::" in front */
    private function settings(): array
    {
        if (! Schema::hasTable('settings')) {
            return [];
        }
        $keys = ['pterodactyl:auth:discord:enabled', 'pterodactyl:auth:discord:client_id', 'pterodactyl:auth:discord:client_secret', 'pterodactyl:auth:registration'];
        $found = [];
        foreach (DB::table('settings')->whereIn('key', array_merge($keys, array_map(fn ($k) => 'settings::'.$k, $keys)))->get(['key', 'value']) as $row) {
            $key = str_starts_with((string) $row->key, 'settings::') ? substr((string) $row->key, 10) : (string) $row->key;
            if ((string) $row->value !== '' && (! isset($found[$key]) || str_starts_with((string) $row->key, 'settings::'))) {
                $found[$key] = (string) $row->value;
            }
        }

        return $found;
    }

    /** @return array<string, string> the Discord lines of the .env file of the panel */
    private function env(): array
    {
        $file = base_path('.env');
        if (! is_readable($file)) {
            return [];
        }
        $found = [];
        foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            if (preg_match('/^\s*(DISCORD_ENABLED|DISCORD_CLIENT_ID|DISCORD_CLIENT_SECRET)\s*=\s*(.*)$/', $line, $m) === 1) {
                $value = trim($m[2]);
                $found[$m[1]] = strlen($value) >= 2 && ($value[0] === '"' || $value[0] === "'") && $value[-1] === $value[0] ? substr($value, 1, -1) : $value;
            }
        }

        return array_filter($found, fn ($v) => $v !== '' && mb_strtolower($v) !== 'null');
    }

    /** encrypt() of the settings page (serialized), or encryptString() */
    private function decrypt(string $value): ?string
    {
        try {
            $plain = Crypt::decrypt($value);

            return is_scalar($plain) ? (string) $plain : null;
        } catch (Throwable) {
        }
        try {
            return Crypt::decryptString($value);
        } catch (Throwable) {
            return null;
        }
    }

    private function empty(mixed $value): bool
    {
        return $value === null || $value === '';
    }
};
