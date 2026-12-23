<?php

declare(strict_types=1);

namespace ModernIndigo\Shop\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A group of offers (Minecraft, FiveM, bots...). An offer belongs to one category at most.
 *
 * @property int $id
 * @property string $name
 * @property int $position
 */
class Category extends Model
{
    protected $table = 'shop_categories';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['position' => 'integer'];
    }

    /** @return HasMany<Offer, $this> */
    public function offers(): HasMany
    {
        return $this->hasMany(Offer::class, 'category_id');
    }
}
