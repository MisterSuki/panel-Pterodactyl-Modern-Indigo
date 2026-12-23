<?php

declare(strict_types=1);

namespace ModernIndigo\Shop\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Pterodactyl\Models\User;

/**
 * One movement of a credit, and what it was for. The credit is always the sum of these.
 *
 * @property int $id
 * @property int $user_id
 * @property string $type
 * @property int $amount_cents
 * @property int $balance_after_cents
 * @property string|null $note
 * @property int|null $payment_id
 * @property int|null $order_id
 * @property int|null $staff_id
 * @property \Carbon\CarbonInterface|null $created_at
 * @property-read User|null $user
 */
class Transaction extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'shop_transactions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'balance_after_cents' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
