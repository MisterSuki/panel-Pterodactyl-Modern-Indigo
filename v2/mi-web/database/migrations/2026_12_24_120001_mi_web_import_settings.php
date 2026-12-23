<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Pterodactyl\Facades\Extensions;

/**
 * Takes the settings of the subdomains, the websites and the mail of Modern Indigo 1.x into the settings of the
 * extension. A setting already set on the extension is never replaced. The key of the mail agent is kept as its
 * hash, so the agent already installed keeps working. Self-contained: it runs before the classes of the extension load.
 */
return new class extends Migration
{
    private const MAP = [
        'subdomains:blacklist' => 'subdomain_blacklist',
        'subdomains:records' => 'subdomain_records',
        'subdomains:default_limit' => 'subdomain_default_limit',
        'subdomains:user_domains' => 'custom_domains',
        'web:acme_email' => 'acme_email',
        'web:max_domains' => 'web_max_domains',
        'mail:hostname' => 'mail_hostname',
        'mail:webmail' => 'mail_webmail',
        'mail:max_boxes' => 'mail_max_boxes',
        'mail:quota_mb' => 'mail_quota_mb',
        'mail:token' => 'mail_token_hash',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        $store = Extensions::settings('mi-web');
        $rows = DB::table('settings')->whereIn('key', array_keys(self::MAP))->pluck('value', 'key');

        foreach (self::MAP as $old => $key) {
            $value = $rows[$old] ?? null;
            if ($value === null || $value === '' || $store->get($key) !== null) {
                continue;
            }
            $store->set($key, (string) $value);
        }
    }

    public function down(): void {}
};
