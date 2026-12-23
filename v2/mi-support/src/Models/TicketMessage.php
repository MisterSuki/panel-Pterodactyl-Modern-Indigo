<?php

declare(strict_types=1);

namespace ModernIndigo\Support\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Pterodactyl\Models\User;

/**
 * One message of a ticket. An internal note is written between staff members: the person never sees it.
 *
 * @property int $id
 * @property int $ticket_id
 * @property int $user_id
 * @property string $body
 * @property bool $is_staff
 * @property bool $is_internal
 * @property \Carbon\CarbonInterface $created_at
 * @property-read User|null $author
 */
class TicketMessage extends Model
{
    protected $table = 'ticket_messages';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['ticket_id' => 'integer', 'user_id' => 'integer', 'is_staff' => 'boolean', 'is_internal' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
