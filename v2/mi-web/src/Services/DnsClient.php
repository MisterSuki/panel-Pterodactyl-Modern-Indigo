<?php

declare(strict_types=1);

namespace ModernIndigo\Web\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use ModernIndigo\Web\Models\Zone;
use Pterodactyl\Exceptions\DisplayException;

/**
 * Talks to the DNS provider of a domain: Cloudflare, Bunny.net DNS or PowerDNS.
 *
 * A record is an array: type (A, AAAA, CNAME, TXT or SRV), name (the full name, without the final dot), ttl (0 = the
 * provider's automatic value), and content (A, AAAA, CNAME, TXT) or priority, weight, port and target (SRV); proxied
 * for Cloudflare. create() gives the record back with the "id" of the provider, which delete() needs.
 */
class DnsClient
{
    private const array BUNNY_TYPES = ['A' => 0, 'AAAA' => 1, 'CNAME' => 2, 'TXT' => 3, 'SRV' => 8];

    public function __construct(private readonly Zone $domain) {}

    /**
     * Checks that the keys work and that the zone is there.
     *
     * @throws DisplayException
     */
    public function test(): void
    {
        $this->zone(true);
    }

    /**
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>
     *
     * @throws DisplayException
     */
    public function create(array $record): array
    {
        $zone = $this->zone();

        switch ($this->domain->provider) {
            case 'cloudflare':
                $body = ['type' => $record['type'], 'name' => $record['name'], 'ttl' => $record['ttl'] > 0 ? $record['ttl'] : 1];
                if ($record['type'] === 'SRV') {
                    $body['data'] = ['priority' => (int) $record['priority'], 'weight' => (int) $record['weight'], 'port' => (int) $record['port'], 'target' => $record['target']];
                } else {
                    $body['content'] = $record['content'];
                    if (in_array($record['type'], ['A', 'AAAA', 'CNAME'], true)) {
                        $body['proxied'] = (bool) ($record['proxied'] ?? false);
                    }
                }
                $response = $this->cloudflare()->post("zones/{$zone}/dns_records", $body);
                $this->ensure($response, (string) $record['name']);
                $record['id'] = (string) $response->json('result.id');

                return $record;

            case 'bunny':
                $body = [
                    'Type' => self::BUNNY_TYPES[$record['type']],
                    'Name' => $this->relative((string) $record['name']),
                    'Ttl' => $record['ttl'] > 0 ? $record['ttl'] : 300,
                    'Value' => $record['type'] === 'SRV' ? $record['target'] : $record['content'],
                ];
                if ($record['type'] === 'SRV') {
                    $body += ['Priority' => (int) $record['priority'], 'Weight' => (int) $record['weight'], 'Port' => (int) $record['port']];
                }
                $response = $this->bunny()->put("dnszone/{$zone}/records", $body);
                $this->ensure($response, (string) $record['name']);
                $record['id'] = (string) $response->json('Id');

                return $record;

            case 'powerdns':
                $response = $this->powerdns()->patch($this->powerdnsZonePath($zone), ['rrsets' => [[
                    'name' => $record['name'].'.',
                    'type' => $record['type'],
                    'ttl' => $record['ttl'] > 0 ? $record['ttl'] : 3600,
                    'changetype' => 'REPLACE',
                    'records' => [['content' => $this->powerdnsContent($record), 'disabled' => false]],
                ]]]);
                $this->ensure($response, (string) $record['name']);
                $record['id'] = null;

                return $record;
        }

        throw Fail::with('dns_provider');
    }

    /**
     * Removes a record. A record that is already gone is not an error.
     *
     * @param  array<string, mixed>  $record
     *
     * @throws DisplayException
     */
    public function delete(array $record): void
    {
        $zone = $this->zone();

        switch ($this->domain->provider) {
            case 'cloudflare':
                if (empty($record['id'])) {
                    return;
                }
                $response = $this->cloudflare()->delete("zones/{$zone}/dns_records/{$record['id']}");
                break;
            case 'bunny':
                if (empty($record['id'])) {
                    return;
                }
                $response = $this->bunny()->delete("dnszone/{$zone}/records/{$record['id']}");
                break;
            case 'powerdns':
                $response = $this->powerdns()->patch($this->powerdnsZonePath($zone), ['rrsets' => [[
                    'name' => $record['name'].'.',
                    'type' => $record['type'],
                    'changetype' => 'DELETE',
                ]]]);
                break;
            default:
                return;
        }

        if ($response->status() !== 404) {
            $this->ensure($response, (string) $record['name']);
        }
    }

    /**
     * The id of the zone at the provider, looked up once and kept on the domain.
     *
     * @throws DisplayException
     */
    private function zone(bool $fresh = false): string
    {
        if (! $fresh && $this->domain->zone_id) {
            return $this->domain->zone_id;
        }
        $name = $this->domain->domain;

        switch ($this->domain->provider) {
            case 'cloudflare':
                $response = $this->cloudflare()->get('zones', ['name' => $name]);
                $this->ensure($response, $name);
                $id = (string) $response->json('result.0.id', '');
                break;
            case 'bunny':
                $response = $this->bunny()->get('dnszone', ['search' => $name, 'perPage' => 1000]);
                $this->ensure($response, $name);
                $id = '';
                foreach ((array) $response->json('Items', []) as $zone) {
                    if (mb_strtolower((string) ($zone['Domain'] ?? '')) === mb_strtolower($name)) {
                        $id = (string) $zone['Id'];
                    }
                }
                break;
            case 'powerdns':
                $response = $this->powerdns()->get($this->powerdnsZonePath($name.'.'));
                $this->ensure($response, $name);
                $id = (string) $response->json('id', '');
                break;
            default:
                throw Fail::with('dns_provider');
        }

        if ($id === '') {
            throw Fail::with('dns_zone', ['zone' => $name, 'provider' => $this->domain->providerName()]);
        }
        if ($this->domain->exists && $this->domain->zone_id !== $id) {
            $this->domain->forceFill(['zone_id' => $id])->saveQuietly();
        } else {
            $this->domain->zone_id = $id;
        }

        return $id;
    }

    private function cloudflare(): PendingRequest
    {
        return Http::baseUrl('https://api.cloudflare.com/client/v4/')
            ->withToken((string) ($this->domain->secrets()['token'] ?? ''))
            ->acceptJson()->connectTimeout(5)->timeout(15);
    }

    private function bunny(): PendingRequest
    {
        return Http::baseUrl('https://api.bunny.net/')
            ->withHeaders(['AccessKey' => (string) ($this->domain->secrets()['key'] ?? '')])
            ->acceptJson()->connectTimeout(5)->timeout(15);
    }

    private function powerdns(): PendingRequest
    {
        $secrets = $this->domain->secrets();

        return Http::baseUrl(mb_rtrim((string) ($secrets['url'] ?? ''), '/').'/api/v1/')
            ->withHeaders(['X-API-Key' => (string) ($secrets['key'] ?? '')])
            ->acceptJson()->connectTimeout(5)->timeout(15);
    }

    private function powerdnsZonePath(string $zone): string
    {
        $server = (string) ($this->domain->secrets()['server'] ?? '') ?: 'localhost';

        return 'servers/'.rawurlencode($server).'/zones/'.rawurlencode($zone);
    }

    /** @param array<string, mixed> $record */
    private function powerdnsContent(array $record): string
    {
        return match ($record['type']) {
            'CNAME' => mb_rtrim((string) $record['content'], '.').'.',
            'TXT' => '"'.str_replace('"', '\"', (string) $record['content']).'"',
            'SRV' => sprintf('%d %d %d %s.', $record['priority'], $record['weight'], $record['port'], mb_rtrim((string) $record['target'], '.')),
            default => (string) $record['content'],
        };
    }

    /** The name of a record relative to the zone ("" for the zone itself). */
    private function relative(string $name): string
    {
        $suffix = '.'.$this->domain->domain;

        return str_ends_with($name, $suffix) ? substr($name, 0, -strlen($suffix)) : ($name === $this->domain->domain ? '' : $name);
    }

    /** @throws DisplayException */
    private function ensure(Response $response, string $what): void
    {
        if ($response->successful()) {
            return;
        }
        $detail = (string) ($response->json('errors.0.message') ?? $response->json('Message') ?? $response->json('error') ?? '');

        throw new DisplayException(mb_trim(Fail::text('dns_refused', [
            'provider' => $this->domain->providerName(),
            'name' => $what,
            'status' => $response->status(),
        ]).' '.mb_substr($detail, 0, 200)));
    }
}
