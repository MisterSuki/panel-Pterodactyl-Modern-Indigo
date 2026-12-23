<?php

declare(strict_types=1);

namespace ModernIndigo\Shop\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A change of resources made during a month, with the part of the month left to pay, waiting for the next invoice.
 *
 * @property int $id
 * @property int $user_id
 * @property int $order_id
 * @property string $description
 * @property int $amount_cents
 * @property int|null $invoice_id
 */
class ResourceChange extends Model
{
    protected $table = 'shop_resource_changes';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount_cents' => 'integer'];
    }
}
