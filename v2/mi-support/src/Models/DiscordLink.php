<?php

declare(strict_types=1);

namespace ModernIndigo\Support\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Pterodactyl\Models\User;

/**
 * The Discord account a person linked to the panel: used to sign in with Discord, for the bot to know who writes to it,
 * and to send them private messages.
 *
 * @property int $user_id
 * @property string $discord_id
 * @property string|null $discord_username
 * @property-read User|null $user
 */
class DiscordLink extends Model
{
    protected $table = 'mi_discord_links';

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $guarded = [];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
