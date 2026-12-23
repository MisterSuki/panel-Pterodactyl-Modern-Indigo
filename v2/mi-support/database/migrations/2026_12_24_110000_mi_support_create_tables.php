<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The tickets and the Discord accounts linked to the panel. A panel that comes from Modern Indigo 1.x already has the
 * tickets: they are kept as they are. The Discord accounts were two columns of the users; they get a table of their own,
 * so the extension never changes a table of the panel.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tickets')) {
            Schema::create('tickets', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('user_id');
                $table->unsignedInteger('server_id')->nullable();
                $table->string('subject', 191);
                $table->string('category', 32)->default('general');
                $table->string('priority', 16)->default('normal');
                $table->string('status', 16)->default('open')->index();
                $table->unsignedInteger('assigned_to')->nullable();
                $table->unsignedBigInteger('user_read_id')->default(0);
                $table->dateTime('last_message_at')->nullable()->index();
                $table->dateTime('closed_at')->nullable();
                $table->unsignedInteger('closed_by')->nullable();
                $table->timestamps();

                $table->index(['user_id', 'status']);
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('ticket_messages')) {
            Schema::create('ticket_messages', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('ticket_id');
                $table->unsignedInteger('user_id');
                $table->text('body');
                $table->boolean('is_staff')->default(false);
                $table->boolean('is_internal')->default(false);
                $table->timestamps();

                $table->index(['ticket_id', 'id']);
                $table->foreign('ticket_id')->references('id')->on('tickets')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('mi_discord_links')) {
            Schema::create('mi_discord_links', function (Blueprint $table) {
                $table->unsignedInteger('user_id')->primary();
                $table->string('discord_id', 32)->unique();
                $table->string('discord_username', 191)->nullable();
                $table->timestamps();

                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            });

            if (Schema::hasColumn('users', 'discord_id')) {
                $now = now();
                foreach (DB::table('users')->whereNotNull('discord_id')->get(['id', 'discord_id', 'discord_username']) as $user) {
                    DB::table('mi_discord_links')->insertOrIgnore([
                        'user_id' => $user->id,
                        'discord_id' => (string) $user->discord_id,
                        'discord_username' => $user->discord_username,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        // The tickets are kept: they are the conversations of the people. Only the copy of the links goes.
        Schema::dropIfExists('mi_discord_links');
    }
};
