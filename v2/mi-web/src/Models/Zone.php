<?php

declare(strict_types=1);

namespace ModernIndigo\Web\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Crypt;

/**
 * A domain of the panel, at a DNS provider, under which the servers get subdomains. Its keys are kept encrypted.
 *
 * @property int $id
 * @property string $domain
 * @property string $provider
 * @property string $credentials
 * @property string|null $zone_id
 * @property bool $available
 */
class Zone extends Model
{
    public const array PROVIDERS = [
        'cloudflare' => 'Cloudflare',
        'bunny' => 'Bunny.net DNS',
        'powerdns' => 'PowerDNS',
    ];

    /** The keys each provider needs. */
    public const array FIELDS = [
        'cloudflare' => ['token'],
        'bunny' => ['key'],
        'powerdns' => ['url', 'key', 'server'],
    ];

    protected $table = 'subdomain_domains';

    protected $guarded = ['id'];

    protected $hidden = ['credentials'];

    protected function casts(): array
    {
        return ['available' => 'boolean'];
    }

    /** @return HasMany<Subdomain, $this> */
    public function subdomains(): HasMany
    {
        return $this->hasMany(Subdomain::class, 'domain_id');
    }

    /** @return array<string, string> */
    public function secrets(): array
    {
        try {
            $data = json_decode(Crypt::decryptString((string) $this->credentials), true);
        } catch (DecryptException) {
            return [];
        }

        return is_array($data) ? $data : [];
    }

    /** @param array<string, string> $values */
    public function setSecrets(array $values): void
    {
        $this->credentials = Crypt::encryptString((string) json_encode($values));
    }

    public function providerName(): string
    {
        return self::PROVIDERS[$this->provider] ?? $this->provider;
    }
}
