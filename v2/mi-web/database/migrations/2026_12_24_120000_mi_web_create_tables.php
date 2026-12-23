<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The domains, the websites and the mail of the servers. A panel that comes from Modern Indigo 1.x already has these
 * tables: they are kept as they are. The subdomain limit of a server was a column of the servers; it gets a table of its
 * own, so the extension never changes a table of the panel.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('subdomain_domains')) {
            Schema::create('subdomain_domains', function (Blueprint $table) {
                $table->increments('id');
                $table->string('domain', 191)->unique();
                $table->string('provider', 32);
                $table->text('credentials');
                $table->string('zone_id', 191)->nullable();
                $table->boolean('available')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('server_subdomains')) {
            Schema::create('server_subdomains', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('server_id');
                $table->unsignedInteger('domain_id');
                $table->string('name', 63);
                $table->unsignedInteger('allocation_id')->nullable();
                $table->string('notes', 191)->nullable();
                $table->text('records')->nullable();
                $table->timestamps();

                $table->unique(['domain_id', 'name']);
                $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
                $table->foreign('domain_id')->references('id')->on('subdomain_domains')->cascadeOnDelete();
                $table->foreign('allocation_id')->references('id')->on('allocations')->nullOnDelete();
            });
        }

        if (! Schema::hasTable('server_custom_domains')) {
            Schema::create('server_custom_domains', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('server_id');
                $table->string('hostname', 191)->unique();
                $table->unsignedInteger('allocation_id')->nullable();
                $table->string('notes', 191)->nullable();
                $table->timestamp('verified_at')->nullable();
                $table->timestamps();

                $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
                $table->foreign('allocation_id')->references('id')->on('allocations')->nullOnDelete();
            });
        }

        if (! Schema::hasTable('server_web_domains')) {
            Schema::create('server_web_domains', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('server_id');
                $table->string('hostname', 191)->unique();
                $table->unsignedInteger('custom_domain_id')->nullable();
                $table->unsignedInteger('subdomain_id')->nullable();
                $table->boolean('www')->default(false);
                $table->string('ssl_status', 16)->default('pending');
                $table->string('ssl_error', 500)->nullable();
                $table->timestamps();

                $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
                $table->foreign('custom_domain_id')->references('id')->on('server_custom_domains')->cascadeOnDelete();
                $table->foreign('subdomain_id')->references('id')->on('server_subdomains')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('website_monitors')) {
            Schema::create('website_monitors', function (Blueprint $table) {
                $table->unsignedInteger('server_id')->primary();
                $table->string('url', 255)->nullable();
                $table->string('state', 12)->default('unknown');
                $table->unsignedSmallInteger('status_code')->nullable();
                $table->unsignedInteger('response_ms')->nullable();
                $table->unsignedTinyInteger('failures')->default(0);
                $table->timestamp('down_since')->nullable();
                $table->boolean('alerted')->default(false);
                $table->string('last_error', 191)->nullable();
                $table->timestamp('last_checked_at')->nullable();
                $table->timestamp('ssl_expires_at')->nullable();
                $table->timestamp('ssl_checked_at')->nullable();
                $table->timestamp('ssl_warned_at')->nullable();
                $table->timestamps();

                $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('website_monitor_samples')) {
            Schema::create('website_monitor_samples', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('server_id');
                $table->boolean('ok');
                $table->unsignedInteger('ms')->nullable();
                $table->timestamp('created_at')->nullable();

                $table->index(['server_id', 'created_at']);
            });
        }

        if (! Schema::hasTable('server_mail_domains')) {
            Schema::create('server_mail_domains', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('server_id');
                $table->string('hostname', 191)->unique();
                $table->text('dkim')->nullable();
                $table->timestamps();

                $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('server_mail_boxes')) {
            Schema::create('server_mail_boxes', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('server_id');
                $table->unsignedInteger('mail_domain_id');
                $table->string('local_part', 64);
                $table->string('address', 191)->unique();
                $table->text('password');
                $table->unsignedInteger('quota_mb');
                $table->unsignedBigInteger('used_bytes')->nullable();
                $table->timestamps();

                $table->index('server_id');
                $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
                $table->foreign('mail_domain_id')->references('id')->on('server_mail_domains')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('mi_web_server_limits')) {
            Schema::create('mi_web_server_limits', function (Blueprint $table) {
                $table->unsignedInteger('server_id')->primary();
                $table->unsignedInteger('subdomain_limit')->nullable();
                $table->timestamps();

                $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
            });

            if (Schema::hasColumn('servers', 'subdomain_limit')) {
                $now = now();
                foreach (DB::table('servers')->whereNotNull('subdomain_limit')->get(['id', 'subdomain_limit']) as $server) {
                    DB::table('mi_web_server_limits')->insertOrIgnore([
                        'server_id' => $server->id,
                        'subdomain_limit' => $server->subdomain_limit,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        // The domains, sites and mailboxes of the people are kept. Only the copy of the limits goes.
        Schema::dropIfExists('mi_web_server_limits');
    }
};
