<?php

declare(strict_types=1);

namespace ModernIndigo\Assistant\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Pterodactyl\Models\User;

/**
 * A link that connects the Claude app to the panel (an MCP connector), with the rights of its owner. Only the sha256
 * of its secret is kept.
 *
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string $token_hash
 * @property bool $read_only
 * @property \Illuminate\Support\Carbon|null $last_used_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property User $user
 */
class ClaudeConnection extends Model
{
    protected $table = 'claude_connections';

    protected $fillable = ['user_id', 'name', 'token_hash', 'read_only', 'last_used_at'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['user_id' => 'integer', 'read_only' => 'boolean', 'last_used_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
