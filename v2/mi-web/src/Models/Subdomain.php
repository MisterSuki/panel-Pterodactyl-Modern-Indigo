<?php

declare(strict_types=1);

namespace ModernIndigo\Web\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Server;

/**
 * A subdomain of a server under a domain of the panel. `records` holds the DNS records made for it (with the id the
 * provider gave each one), so they can be removed again.
 *
 * @property int $id
 * @property int $server_id
 * @property int $domain_id
 * @property string $name
 * @property int|null $allocation_id
 * @property string|null $notes
 * @property list<array<string, mixed>>|null $records
 * @property-read Zone|null $domain
 * @property-read Server|null $server
 * @property-read Allocation|null $allocation
 */
class Subdomain extends Model
{
    protected $table = 'server_subdomains';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['records' => 'array', 'server_id' => 'integer', 'domain_id' => 'integer', 'allocation_id' => 'integer'];
    }

    public function fqdn(): string
    {
        return $this->name.'.'.($this->domain->domain ?? '');
    }

    /** @return BelongsTo<Zone, $this> */
    public function domain(): BelongsTo
    {
        return $this->belongsTo(Zone::class, 'domain_id');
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
