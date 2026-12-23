<?php

declare(strict_types=1);

namespace ModernIndigo\Shop\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Pterodactyl\Models\User;

/**
 * Money asked from a provider (Stripe, PayPal, SumUp) to add credit, and what to do with it once it is paid.
 *
 * @property int $id
 * @property string $token
 * @property int $user_id
 * @property string $provider
 * @property string|null $provider_ref
 * @property int $amount_cents
 * @property string $currency
 * @property string $status
 * @property int|null $buy_offer_id
 * @property int|null $renew_order_id
 * @property string|null $checkout_url
 * @property \Carbon\CarbonInterface|null $paid_at
 * @property \Carbon\CarbonInterface|null $created_at
 * @property-read User|null $user
 */
class Payment extends Model
{
    public const string PENDING = 'pending';

    public const string PAID = 'paid';

    public const string FAILED = 'failed';

    protected $table = 'shop_payments';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'paid_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
