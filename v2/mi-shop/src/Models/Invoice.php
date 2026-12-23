<?php

declare(strict_types=1);

namespace ModernIndigo\Shop\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The bill of a month: the recurring cost of the resources plus the changes made during the month, paid from the credit.
 *
 * @property int $id
 * @property int $user_id
 * @property string $period
 * @property string $status
 * @property int $total_cents
 * @property \Carbon\CarbonInterface|null $due_at
 * @property \Carbon\CarbonInterface|null $paid_at
 */
class Invoice extends Model
{
    public const string OPEN = 'open';

    public const string PAID = 'paid';

    public const string VOID = 'void';

    protected $table = 'shop_invoices';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['total_cents' => 'integer', 'due_at' => 'datetime', 'paid_at' => 'datetime'];
    }

    /** @return HasMany<InvoiceLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class, 'invoice_id');
    }

    public function isOverdue(): bool
    {
        return $this->status === self::OPEN && $this->due_at !== null && $this->due_at->isPast();
    }
}
