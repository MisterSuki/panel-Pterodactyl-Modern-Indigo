<?php

declare(strict_types=1);

namespace ModernIndigo\Web\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Server;

/**
 * A domain of the person, that they point at their server in their own DNS. verified_at says the panel saw it lead there.
 *
 * @property int $id
 * @property int $server_id
 * @property string $hostname
 * @property int|null $allocation_id
 * @property string|null $notes
 * @property \Carbon\CarbonInterface|null $verified_at
 * @property-read Server|null $server
 * @property-read Allocation|null $allocation
 */
class CustomDomain extends Model
{
    protected $table = 'server_custom_domains';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['verified_at' => 'datetime', 'server_id' => 'integer', 'allocation_id' => 'integer'];
    }

    /** @return BelongsTo<Server, $this> */
    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    /** @return BelongsTo<Allocation, $this> */
    public function allocation(): BelongsTo
    {
        return $this->belongsTo(Allocation::class);
    }
}
