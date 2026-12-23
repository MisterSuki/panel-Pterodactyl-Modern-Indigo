<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The changes of files prepared by the AI assistant (or made from Claude), and the links of the Claude app. A panel that
 * comes from Modern Indigo 1.x already has both tables: they are kept as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('assistant_file_changes')) {
            Schema::create('assistant_file_changes', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('server_id');
                $table->unsignedInteger('user_id');
                $table->string('path', 255);
                $table->string('summary', 255)->default('');
                $table->longText('before')->nullable();
                $table->longText('after');
                $table->longText('hunks');
                $table->string('state', 16)->default('proposed');
                $table->timestamp('applied_at')->nullable();
                $table->timestamp('reverted_at')->nullable();
                $table->timestamps();

                $table->index(['server_id', 'id']);
                $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('claude_connections')) {
            Schema::create('claude_connections', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('user_id');
                $table->string('name', 60);
                $table->char('token_hash', 64)->unique();
                $table->boolean('read_only')->default(false);
                $table->timestamp('last_used_at')->nullable();
                $table->timestamps();

                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            });
        }
    }

    public function down(): void {}
};
