<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Pterodactyl\Facades\Extensions;

/**
 * Takes the settings of the AI assistant of Modern Indigo 1.x into the settings of the extension: on or off, the Groq
 * key (the one saved in the admin area, else GROQ_API_KEY of .env), the model, who may use it and the questions a day.
 * A setting already set on the extension is never replaced. Self-contained: it runs before the classes of the extension
 * are loaded.
 */
return new class extends Migration
{
    private const MAP = [
        'assistant:enabled' => 'enabled',
        'assistant:model' => 'model',
        'assistant:audience' => 'audience',
        'assistant:daily' => 'daily',
    ];

    public function up(): void
    {
        $store = Extensions::settings('mi-assistant');
        $rows = Schema::hasTable('settings')
            ? DB::table('settings')->whereIn('key', [...array_keys(self::MAP), 'assistant:key'])->pluck('value', 'key')
            : collect();

        foreach (self::MAP as $old => $key) {
            $value = $rows[$old] ?? null;
            if ($value === null || $value === '' || $store->get($key) !== null) {
                continue;
            }
            $store->set($key, match ($key) {
                'enabled' => $value === '1',
                'daily' => max(0, min(10000, (int) $value)),
                'audience' => $value === 'staff' ? 'staff' : 'all',
                default => (string) $value,
            });
        }

        if ($store->get('groq_key') === null) {
            $key = null;
            if (($rows['assistant:key'] ?? '') !== '') {
                try {
                    $key = Crypt::decryptString((string) $rows['assistant:key']);
                } catch (Throwable) {
                    $key = null;
                }
            }
            // GROQ_API_KEY of .env, read from the file: env() gives nothing once the configuration is cached.
            $key ??= $this->envKey();
            if ($key !== '') {
                $store->setSecret('groq_key', $key);
            }
        }
    }

    public function down(): void {}

    private function envKey(): string
    {
        $file = base_path('.env');
        if (! is_file($file)) {
            return '';
        }
        try {
            return trim((string) (Dotenv\Dotenv::parse((string) file_get_contents($file))['GROQ_API_KEY'] ?? ''));
        } catch (Throwable) {
            return '';
        }
    }
};
