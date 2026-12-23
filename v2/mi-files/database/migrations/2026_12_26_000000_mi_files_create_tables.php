<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The files of the users, their shared folders and their conversions. A panel that comes from Modern Indigo 1.x
 * already has them: they are kept as they are (the files stay in storage/app/user-files). The space given to one user
 * was a column of the users: it gets a table of its own, so the extension never changes a table of the panel.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('user_files')) {
            Schema::create('user_files', function (Blueprint $table) {
                $table->increments('id');
                $table->char('uuid', 36)->unique();
                $table->unsignedInteger('user_id');
                $table->string('name', 191);
                $table->string('folder', 191)->default('');
                $table->string('path', 191);
                $table->string('mime', 100);
                $table->unsignedBigInteger('size');
                $table->string('token', 32)->unique();
                $table->boolean('public')->default(true);
                $table->unsignedInteger('views')->default(0);
                $table->timestamps();
                $table->index('user_id');
                $table->index(['user_id', 'folder']);
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            });
        } elseif (! Schema::hasColumn('user_files', 'folder')) {
            Schema::table('user_files', function (Blueprint $table) {
                $table->string('folder', 191)->default('');
                $table->index(['user_id', 'folder']);
            });
        }
        if (! Schema::hasTable('user_folder_shares')) {
            Schema::create('user_folder_shares', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('user_id');
                $table->string('folder', 191);
                $table->char('token', 24)->unique();
                $table->unsignedInteger('views')->default(0);
                $table->timestamps();
                $table->unique(['user_id', 'folder']);
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            });
        }
        if (! Schema::hasTable('user_file_conversions')) {
            Schema::create('user_file_conversions', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('user_id');
                $table->unsignedInteger('file_id')->nullable();
                $table->string('name', 191);
                $table->string('format', 8);
                $table->string('state', 10)->default('queued');
                $table->unsignedTinyInteger('progress')->default(0);
                $table->string('error', 191)->nullable();
                $table->unsignedInteger('result_id')->nullable();
                $table->timestamps();
                $table->index(['user_id', 'state']);
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            });
        }
        if (! Schema::hasTable('mi_file_limits')) {
            Schema::create('mi_file_limits', function (Blueprint $table) {
                $table->unsignedInteger('user_id')->primary();
                $table->unsignedBigInteger('quota');
                $table->timestamps();
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            });
            // The space given to some users on 1.x.
            if (Schema::hasColumn('users', 'file_quota')) {
                $now = now();
                foreach (DB::table('users')->whereNotNull('file_quota')->get(['id', 'file_quota']) as $row) {
                    DB::table('mi_file_limits')->insert(['user_id' => $row->id, 'quota' => (int) $row->file_quota, 'created_at' => $now, 'updated_at' => $now]);
                }
            }
        }
    }

    // The tables may come from 1.x, with the files of the people: they are never dropped.
    public function down(): void {}
};
