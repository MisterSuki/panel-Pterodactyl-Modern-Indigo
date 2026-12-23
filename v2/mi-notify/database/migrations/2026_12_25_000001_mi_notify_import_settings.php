<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Pterodactyl\Facades\Extensions;

/**
 * Takes the settings of the status page and the keys of the phone notifications of Modern Indigo 1.x, so the phones
 * that turned them on keep getting them. A setting already set on the extension is never replaced. Self-contained: it
 * runs before the classes of the extension are loaded.
 */
return new class extends Migration
{
    private const MAP = [
        'status:enabled' => 'status_enabled',
        'status:title' => 'status_title',
        'status:show_nodes' => 'status_show_nodes',
        'status:show_vps' => 'status_show_vps',
        'webpush:public' => 'webpush_public',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        $store = Extensions::settings('mi-notify');
        $rows = DB::table('settings')->whereIn('key', [...array_keys(self::MAP), 'webpush:private'])->pluck('value', 'key');

        foreach (self::MAP as $old => $key) {
            $value = $rows[$old] ?? null;
            if ($value === null || $store->get($key) !== null) {
                continue;
            }
            $store->set($key, str_starts_with($key, 'status_') && $key !== 'status_title' ? $value === '1' : (string) $value);
        }

        $private = $rows['webpush:private'] ?? null;
        if (is_string($private) && $private !== '' && $store->get('webpush_private') === null && $store->get('webpush_public') === ($rows['webpush:public'] ?? null)) {
            try {
                $store->setSecret('webpush_private', Crypt::decryptString($private));
            } catch (Throwable) {
                $store->forget('webpush_public');
            }
        }
    }

    public function down(): void {}
};
