<?php

declare(strict_types=1);

namespace ModernIndigo\Notify\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A maintenance shown on the status page: what it concerns (the panel, nodes, VPS hosts) and when.
 *
 * @property int $id
 * @property string $title
 * @property string|null $body
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property array<int, string> $components
 */
class StatusMaintenance extends Model
{
    protected $table = 'status_maintenances';

    protected $fillable = ['title', 'body', 'starts_at', 'ends_at', 'components'];

    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'components' => 'array'];

    public function isActive(): bool
    {
        return $this->starts_at->lte(now()) && $this->ends_at->gt(now());
    }

    public function isUpcoming(): bool
    {
        return $this->starts_at->gt(now());
    }

    public function covers(string $component): bool
    {
        return in_array($component, (array) $this->components, true);
    }
}
