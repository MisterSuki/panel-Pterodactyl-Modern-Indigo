<?php

declare(strict_types=1);

namespace ModernIndigo\Shop\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Location;

/**
 * What is sold, and the server that is made when it is bought.
 *
 * @property int $id
 * @property string $name
 * @property string|null $description
 * @property int $price_cents
 * @property int $duration_days
 * @property int $egg_id
 * @property int $location_id
 * @property int|null $category_id
 * @property int $memory
 * @property int $disk
 * @property int $cpu
 * @property int $database_limit
 * @property int $allocation_limit
 * @property int $backup_limit
 * @property array<string, string>|null $environment
 * @property int|null $stock
 * @property bool $enabled
 * @property bool $featured
 * @property int $position
 * @property-read Egg|null $egg
 * @property-read Location|null $location
 * @property-read Category|null $category
 */
class Offer extends Model
{
    protected $table = 'shop_offers';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'price_cents' => 'integer',
            'duration_days' => 'integer',
            'memory' => 'integer',
            'disk' => 'integer',
            'cpu' => 'integer',
            'database_limit' => 'integer',
            'allocation_limit' => 'integer',
            'backup_limit' => 'integer',
            'environment' => 'array',
            'stock' => 'integer',
            'enabled' => 'boolean',
            'featured' => 'boolean',
            'position' => 'integer',
        ];
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    /** @return BelongsTo<Egg, $this> */
    public function egg(): BelongsTo
    {
        return $this->belongsTo(Egg::class);
    }

    /** @return BelongsTo<Location, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function isAvailable(): bool
    {
        return $this->enabled && ($this->stock === null || $this->stock > 0);
    }
}
