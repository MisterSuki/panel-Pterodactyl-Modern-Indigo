<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The bell, the alerts of the servers, the phones that get the notifications, the maintenances and the samples of the
 * status page. A panel that comes from Modern Indigo 1.x already has these tables: they are kept as they are, with
 * their notifications and settings.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('panel_notifications')) {
            Schema::create('panel_notifications', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('user_id')->nullable()->index();
                $table->string('kind', 16)->default('info');
                $table->string('title', 191);
                $table->text('body')->nullable();
                $table->string('url', 500)->nullable();
                $table->boolean('public')->default(false);
                $table->timestamp('created_at')->nullable()->index();
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            });
        }
        if (! Schema::hasTable('panel_notification_reads')) {
            Schema::create('panel_notification_reads', function (Blueprint $table) {
                $table->unsignedInteger('notification_id');
                $table->unsignedInteger('user_id');
                $table->timestamp('hidden_at')->nullable();
                $table->primary(['notification_id', 'user_id']);
                $table->foreign('notification_id')->references('id')->on('panel_notifications')->cascadeOnDelete();
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            });
        } elseif (! Schema::hasColumn('panel_notification_reads', 'hidden_at')) {
            Schema::table('panel_notification_reads', function (Blueprint $table) {
                $table->timestamp('hidden_at')->nullable();
            });
        }
        if (! Schema::hasTable('server_alerts')) {
            Schema::create('server_alerts', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('server_id')->unique();
                $table->text('webhook')->nullable();
                $table->text('events')->nullable();
                $table->timestamps();
                $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
            });
        }
        if (! Schema::hasTable('node_status_samples')) {
            Schema::create('node_status_samples', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('node_id');
                $table->boolean('online');
                $table->timestamp('created_at')->nullable();
                $table->index(['node_id', 'created_at']);
                $table->foreign('node_id')->references('id')->on('nodes')->cascadeOnDelete();
            });
        }
        if (! Schema::hasTable('status_maintenances')) {
            Schema::create('status_maintenances', function (Blueprint $table) {
                $table->increments('id');
                $table->string('title', 191);
                $table->text('body')->nullable();
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('ends_at')->nullable();
                $table->text('components');
                $table->timestamps();
                $table->index(['starts_at', 'ends_at']);
            });
        }
        // The Proxmox nodes of the VPS (extension mi-vps), for the status page. No foreign key: mi-vps may come later.
        if (! Schema::hasTable('proxmox_node_samples')) {
            Schema::create('proxmox_node_samples', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('host_id');
                $table->string('node', 64);
                $table->boolean('online');
                $table->timestamp('created_at')->nullable();
                $table->index(['host_id', 'node', 'created_at']);
            });
        }
        if (! Schema::hasTable('push_subscriptions')) {
            Schema::create('push_subscriptions', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('user_id');
                $table->text('endpoint');
                $table->char('endpoint_hash', 64)->unique();
                $table->string('p256dh', 200);
                $table->string('auth', 100);
                $table->string('device', 120)->nullable();
                $table->timestamps();
                $table->index('user_id');
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            });
        }
    }

    // The tables may come from 1.x, with the notifications of the people: they are never dropped.
    public function down(): void {}
};
