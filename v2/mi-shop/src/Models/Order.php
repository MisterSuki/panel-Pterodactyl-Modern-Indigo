<?php

declare(strict_types=1);

namespace ModernIndigo\Shop\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * An offer bought by a person, the server it made and until when it is paid. An order without an offer is a server the
 * client built themselves, billed every month.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $offer_id
 * @property string $offer_name
 * @property int|null $server_id
 * @property string $status
 * @property int $price_cents
 * @property int $duration_days
 * @property array<string, int>|null $base_resources
 * @property int $resource_cents
 * @property int $renewals
 * @property \Carbon\CarbonInterface|null $expires_at
 * @property \Carbon\CarbonInterface|null $created_at
 * @property-read User|null $user
 * @property-read Server|null $server
 * @property-read Offer|null $offer
 */
class Order extends Model
{
    public const string PROVISIONING = 'provisioning';

    public const string ACTIVE = 'active';

    public const string EXPIRED = 'expired';

    public const string FAILED = 'failed';

    public const string CANCELLED = 'cancelled';

    public const array STATUSES = [self::PROVISIONING, self::ACTIVE, self::EXPIRED, self::FAILED, self::CANCELLED];

    protected $table = 'shop_orders';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'price_cents' => 'integer',
            'duration_days' => 'integer',
            'renewals' => 'integer',
            'expires_at' => 'datetime',
            'base_resources' => 'array',
            'resource_cents' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Server, $this> */
    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    /** @return BelongsTo<Offer, $this> */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    /** A custom server: built by the client, billed every month, never renewed by a period. */
    public function isCustom(): bool
    {
        return $this->offer_id === null;
    }
}
