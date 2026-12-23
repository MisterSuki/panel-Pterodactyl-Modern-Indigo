<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Pterodactyl\Facades\Extensions;

/**
 * Takes the home page of Modern Indigo 1.x (Administration > Home page): whether it is shown ("home:enabled") and its
 * texts ("home:content", JSON). What the extension already has is never replaced. Self-contained: it runs before the
 * classes of the extension are loaded.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }
        $store = Extensions::settings('mi-landing');
        $rows = DB::table('settings')->whereIn('key', ['home:enabled', 'home:content', 'settings::home:enabled', 'settings::home:content'])->pluck('value', 'key');

        $enabled = $rows['home:enabled'] ?? $rows['settings::home:enabled'] ?? null;
        if ($store->get('enabled') === null && $enabled !== null) {
            $store->set('enabled', (string) $enabled !== '0');
        }

        $content = $rows['home:content'] ?? $rows['settings::home:content'] ?? null;
        $decoded = is_string($content) && $content !== '' ? json_decode($content, true) : null;
        if ($store->get('content') === null && is_array($decoded)) {
            $store->set('content', $decoded);
        }
    }

    public function down(): void {}
};
