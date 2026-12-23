<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Pterodactyl\Facades\Extensions;

/**
 * Takes the settings of the file hosting of Modern Indigo 1.x (open or not, space, types, public links). A setting
 * already set on the extension is never replaced. Self-contained: it runs before the classes of the extension load.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }
        $store = Extensions::settings('mi-files');
        $rows = DB::table('settings')->whereIn('key', ['files:enabled', 'files:quota_mb', 'files:types', 'files:public'])->pluck('value', 'key');
        $map = [
            'files:enabled' => ['enabled', fn ($v) => $v === '1'],
            'files:quota_mb' => ['quota_mb', fn ($v) => max(1, (int) $v)],
            'files:types' => ['types', fn ($v) => $v === 'media' ? 'media' : 'all'],
            'files:public' => ['public', fn ($v) => $v === '1'],
        ];
        foreach ($map as $old => [$key, $cast]) {
            if (isset($rows[$old]) && $store->get($key) === null) {
                $store->set($key, $cast((string) $rows[$old]));
            }
        }
    }

    public function down(): void {}
};
