<?php

declare(strict_types=1);

namespace ModernIndigo\Web\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Pterodactyl\Models\Server;

/**
 * A domain of a website: an own domain or a subdomain of the panel, and the state of its HTTPS certificate as the web
 * agent of the node reports it.
 *
 * @property int $id
 * @property int $server_id
 * @property string $hostname
 * @property int|null $custom_domain_id
 * @property int|null $subdomain_id
 * @property bool $www
 * @property string $ssl_status
 * @property string|null $ssl_error
 * @property-read Server|null $server
 * @property-read CustomDomain|null $custom
 * @property-read Subdomain|null $subdomain
 */
class WebDomain extends Model
{
    public const string SSL_PENDING = 'pending';

    public const string SSL_ACTIVE = 'active';

    public const string SSL_FAILED = 'failed';

    protected $table = 'server_web_domains';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['www' => 'boolean', 'server_id' => 'integer', 'custom_domain_id' => 'integer', 'subdomain_id' => 'integer'];
    }

    /** @return BelongsTo<Server, $this> */
    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    /** @return BelongsTo<CustomDomain, $this> */
    public function custom(): BelongsTo
    {
        return $this->belongsTo(CustomDomain::class, 'custom_domain_id');
    }

    /** @return BelongsTo<Subdomain, $this> */
    public function subdomain(): BelongsTo
    {
        return $this->belongsTo(Subdomain::class, 'subdomain_id');
    }

    /** A subdomain works at once; an own domain once its DNS leads to the server. */
    public function ready(): bool
    {
        return $this->subdomain_id !== null || $this->custom?->verified_at !== null;
    }

    public function url(): string
    {
        return ($this->ssl_status === self::SSL_ACTIVE ? 'https://' : 'http://').$this->hostname;
    }
}
