<?php

declare(strict_types=1);

namespace ModernIndigo\Shop\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Why the shop suspended a server, so it only gives back the servers it suspended itself, and only for that reason.
 *
 * @property int $server_id
 * @property string $reason
 */
class Suspension extends Model
{
    public const string EXPIRED = 'expired';

    public const string CANCELLED = 'cancelled';

    public const string UNPAID = 'unpaid';

    protected $table = 'shop_suspensions';

    protected $primaryKey = 'server_id';

    public $incrementing = false;

    protected $guarded = [];
}
