<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The tables of 1.x, kept as they are when the panel comes from it: the players and the resources read every five
 * minutes, and the automatic backups of the servers.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('server_player_samples')) {
            Schema::create('server_player_samples', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('server_id');
                $table->unsignedSmallInteger('players');
                $table->unsignedSmallInteger('max_players')->nullable();
                $table->timestamp('created_at')->nullable();

                $table->index(['server_id', 'created_at']);
                $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('server_resource_samples')) {
            Schema::create('server_resource_samples', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('server_id');
                // Tenths of a percent of one core (Wings counts 100% per core).
                $table->unsignedInteger('cpu');
                // Megabytes.
                $table->unsignedInteger('memory');
                $table->unsignedInteger('disk');
                $table->timestamp('created_at')->nullable();

                $table->index(['server_id', 'created_at']);
                $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('server_backup_plans')) {
            Schema::create('server_backup_plans', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('server_id')->unique();
                $table->boolean('enabled')->default(true);
                $table->unsignedSmallInteger('interval_hours');
                $table->unsignedTinyInteger('at_hour')->nullable();
                $table->unsignedSmallInteger('keep')->default(3);
                $table->text('ignored')->nullable();
                $table->dateTime('next_run_at')->nullable()->index();
                $table->dateTime('last_run_at')->nullable();
                $table->string('last_error', 255)->nullable();
                $table->timestamps();

                $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        // The statistics and the plans stay: they are the data of the servers, and 1.x has the same tables.
    }
};
