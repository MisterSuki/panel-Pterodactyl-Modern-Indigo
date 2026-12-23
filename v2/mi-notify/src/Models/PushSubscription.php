<?php

declare(strict_types=1);

namespace ModernIndigo\Notify\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A phone or computer where a person turned the notifications on (Web Push).
 *
 * @property int $id
 * @property int $user_id
 * @property string $endpoint
 * @property string $endpoint_hash
 * @property string $p256dh
 * @property string $auth
 * @property string|null $device
 */
class PushSubscription extends Model
{
    protected $table = 'push_subscriptions';

    protected $guarded = ['id'];
}
