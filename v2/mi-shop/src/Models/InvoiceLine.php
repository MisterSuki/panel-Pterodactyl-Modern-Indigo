<?php

declare(strict_types=1);

namespace ModernIndigo\Shop\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $invoice_id
 * @property int|null $order_id
 * @property string $label
 * @property int $amount_cents
 */
class InvoiceLine extends Model
{
    protected $table = 'shop_invoice_lines';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount_cents' => 'integer'];
    }
}
