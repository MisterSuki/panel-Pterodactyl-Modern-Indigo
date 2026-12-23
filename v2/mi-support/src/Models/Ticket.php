<?php

declare(strict_types=1);

namespace ModernIndigo\Support\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * A support ticket: a conversation between a person and the staff. "open" while it waits for the staff, "answered"
 * while it waits for the person, "closed" when it is over. user_read_id is the last message the person has seen.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $server_id
 * @property string $subject
 * @property string $category
 * @property string $priority
 * @property string $status
 * @property int|null $assigned_to
 * @property int $user_read_id
 * @property \Carbon\CarbonInterface|null $last_message_at
 * @property \Carbon\CarbonInterface|null $closed_at
 * @property int|null $closed_by
 * @property \Carbon\CarbonInterface $created_at
 * @property \Carbon\CarbonInterface $updated_at
 * @property-read User|null $user
 * @property-read User|null $assignee
 * @property-read Server|null $server
 */
class Ticket extends Model
{
    public const string OPEN = 'open';

    public const string ANSWERED = 'answered';

    public const string CLOSED = 'closed';

    public const array STATUSES = [self::OPEN, self::ANSWERED, self::CLOSED];

    public const array CATEGORIES = ['general', 'technical', 'billing', 'other'];

    public const array PRIORITIES = ['low', 'normal', 'high', 'urgent'];

    protected $table = 'tickets';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'server_id' => 'integer',
            'assigned_to' => 'integer',
            'user_read_id' => 'integer',
            'last_message_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function isClosed(): bool
    {
        return $this->status === self::CLOSED;
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** @return BelongsTo<Server, $this> */
    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class, 'server_id');
    }

    /** @return HasMany<TicketMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(TicketMessage::class, 'ticket_id')->orderBy('id');
    }
}
