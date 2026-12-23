<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The tables of the VPS. A panel coming from Modern Indigo 1.x already has them, with its hosts, machines, addresses
 * and sub-users: they are kept as they are. The secrets in them are encrypted with the key of the panel, which does
 * not change.
 */
return new class() extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('proxmox_hosts')) {
            Schema::create('proxmox_hosts', function (Blueprint $table) {
                $table->increments('id');
                $table->string('name', 80);
                $table->string('url', 191);
                $table->string('token_id', 191);
                $table->text('token_secret');
                $table->boolean('verify_tls')->default(false);
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('proxmox_vms')) {
            Schema::create('proxmox_vms', function (Blueprint $table) {
                $table->increments('id');
                $table->char('uuid', 36)->unique();
                $table->unsignedInteger('host_id');
                $table->string('node', 64);
                $table->unsignedInteger('vmid');
                $table->unsignedInteger('user_id');
                $table->string('name', 100);
                $table->string('state', 20)->default('ready');
                $table->string('task', 191)->nullable();
                $table->text('error')->nullable();
                $table->unsignedTinyInteger('attempts')->default(0);
                $table->text('spec')->nullable();
                $table->text('password')->nullable();
                $table->timestamps();
                $table->unique(['host_id', 'vmid']);
                $table->index('user_id');
                $table->foreign('host_id')->references('id')->on('proxmox_hosts')->cascadeOnDelete();
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            });
        } elseif (! Schema::hasColumn('proxmox_vms', 'state')) {
            // A panel that stopped between the first two migrations of 1.x.
            Schema::table('proxmox_vms', function (Blueprint $table) {
                $table->string('state', 20)->default('ready');
                $table->string('task', 191)->nullable();
                $table->text('error')->nullable();
                $table->unsignedTinyInteger('attempts')->default(0);
                $table->text('spec')->nullable();
                $table->text('password')->nullable();
            });
        }
        if (! Schema::hasTable('proxmox_ips')) {
            Schema::create('proxmox_ips', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('host_id');
                $table->string('address', 45)->unique();
                $table->unsignedTinyInteger('cidr')->default(32);
                $table->string('gateway', 45);
                $table->string('mac', 17)->nullable();
                $table->unsignedInteger('vm_id')->nullable();
                $table->timestamps();
                $table->foreign('host_id')->references('id')->on('proxmox_hosts')->cascadeOnDelete();
                $table->foreign('vm_id')->references('id')->on('proxmox_vms')->nullOnDelete();
            });
        }
        if (! Schema::hasTable('proxmox_vm_users')) {
            Schema::create('proxmox_vm_users', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('vm_id');
                $table->unsignedInteger('user_id');
                $table->text('permissions');
                $table->timestamps();
                $table->unique(['vm_id', 'user_id']);
                $table->index('user_id');
                $table->foreign('vm_id')->references('id')->on('proxmox_vms')->cascadeOnDelete();
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            });
        }
    }

    /** The VPS of the clients are never dropped with the extension: their machines still run on Proxmox. */
    public function down(): void {}
};
