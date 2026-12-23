<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The passkeys of the users (kept as they are when the panel comes from Modern Indigo 1.x) and where each person was
 * last seen on the panel. Nothing is added to the tables of the panel.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('user_passkeys')) {
            Schema::create('user_passkeys', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('user_id');
                $table->string('name', 64);
                $table->string('rp_id', 191);
                $table->string('credential_id', 191)->unique();
                $table->text('public_key');
                $table->integer('algorithm');
                $table->unsignedBigInteger('sign_count')->default(0);
                $table->string('transports', 191)->nullable();
                $table->timestamp('last_used_at')->nullable();
                $table->timestamps();
                $table->index('user_id');
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            });
        }
        if (! Schema::hasTable('mi_presence')) {
            Schema::create('mi_presence', function (Blueprint $table) {
                $table->unsignedInteger('user_id')->primary();
                $table->dateTime('seen_at')->index();
                $table->string('page', 32)->nullable();
                $table->unsignedInteger('server_id')->nullable();
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            });
        }
    }

    // The passkeys may come from 1.x: they are never dropped.
    public function down(): void {}
};
