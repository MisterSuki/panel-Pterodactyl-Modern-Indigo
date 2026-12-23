<?php

declare(strict_types=1);

namespace ModernIndigo\Web\Services;

use Illuminate\Http\Client\ConnectionException;
use ModernIndigo\Web\Models\ServerLimit;
use ModernIndigo\Web\Models\Subdomain;
use ModernIndigo\Web\Models\Zone;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Server;
use Throwable;

/**
 * Subdomains of the servers: name rules, how many a server may have, and the DNS records made for each one from the
 * templates the administration set ({name}, {domain}, {fqdn}, {ip}, {port}, {server}, {server_name}).
 */
class SubdomainService
{
    public const string DEFAULT_BLACKLIST = "^www$\n^mail$\n^admin$\n^panel$";

    public const array DEFAULT_RECORDS = [
        ['type' => 'address', 'name' => '{name}', 'ttl' => 0, 'proxied' => false],
        ['type' => 'SRV', 'service' => '_minecraft', 'protocol' => '_tcp', 'name' => '{name}', 'ttl' => 0, 'priority' => 0, 'weight' => 5, 'port' => '{port}', 'target' => '{fqdn}'],
    ];

    public function __construct(private readonly WebSettings $settings) {}

    public function blacklist(): string
    {
        return (string) $this->settings->get('subdomain_blacklist', self::DEFAULT_BLACKLIST);
    }

    /** @return list<array<string, mixed>> */
    public function templates(): array
    {
        $raw = $this->settings->get('subdomain_records');
        $raw = is_string($raw) ? json_decode($raw, true) : $raw;

        return is_array($raw) ? $this->cleanTemplates($raw) : self::DEFAULT_RECORDS;
    }

    public function defaultLimit(): int
    {
        return $this->settings->int('subdomain_default_limit', 0, 0, 100);
    }

    /** @param array<int, mixed> $templates */
    public function saveSettings(string $blacklist, array $templates, int $defaultLimit): void
    {
        $lines = array_filter(array_map('trim', preg_split('/\R/', $blacklist) ?: []), fn (string $line): bool => $line !== '');
        $this->settings->set('subdomain_blacklist', implode("\n", array_slice($lines, 0, 200)));
        $this->settings->set('subdomain_records', (string) json_encode($this->cleanTemplates($templates)));
        $this->settings->set('subdomain_default_limit', (string) max(0, min(100, $defaultLimit)));
    }

    /**
     * Only what a template may hold, with every value in its bounds.
     *
     * @param  array<int, mixed>  $raw
     * @return list<array<string, mixed>>
     */
    public function cleanTemplates(array $raw): array
    {
        $clean = [];
        foreach (array_slice(array_values($raw), 0, 10) as $row) {
            if (! is_array($row) || ! in_array($row['type'] ?? '', ['address', 'CNAME', 'TXT', 'SRV'], true)) {
                continue;
            }
            $item = [
                'type' => $row['type'],
                'name' => mb_substr(mb_trim((string) ($row['name'] ?? '{name}')), 0, 120) ?: '{name}',
                'ttl' => max(0, min(86400, (int) ($row['ttl'] ?? 0))),
            ];
            if (in_array($row['type'], ['address', 'CNAME'], true)) {
                $item['proxied'] = filter_var($row['proxied'] ?? false, FILTER_VALIDATE_BOOLEAN);
            }
            if (in_array($row['type'], ['CNAME', 'TXT'], true)) {
                $item['content'] = mb_substr(mb_trim((string) ($row['content'] ?? '')), 0, 255);
            }
            if ($row['type'] === 'SRV') {
                $item['service'] = '_'.mb_ltrim((string) preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($row['service'] ?? '_minecraft')) ?: 'minecraft', '_');
                $item['protocol'] = in_array($row['protocol'] ?? '_tcp', ['_tcp', '_udp', '_tls'], true) ? $row['protocol'] : '_tcp';
                $item['priority'] = max(0, min(65535, (int) ($row['priority'] ?? 0)));
                $item['weight'] = max(0, min(65535, (int) ($row['weight'] ?? 5)));
                $item['port'] = mb_substr(mb_trim((string) ($row['port'] ?? '{port}')), 0, 20) ?: '{port}';
                $item['target'] = mb_substr(mb_trim((string) ($row['target'] ?? '{fqdn}')), 0, 120) ?: '{fqdn}';
            }
            $clean[] = $item;
        }

        return $clean;
    }

    public function limitFor(Server $server): int
    {
        $own = ServerLimit::query()->whereKey($server->id)->value('subdomain_limit');

        return $own === null ? $this->defaultLimit() : max(0, (int) $own);
    }

    public function setLimit(Server $server, ?int $limit): void
    {
        if ($limit === null) {
            ServerLimit::query()->whereKey($server->id)->delete();

            return;
        }
        ServerLimit::query()->updateOrCreate(['server_id' => $server->id], ['subdomain_limit' => max(0, min(100, $limit))]);
    }

    /** @throws DisplayException */
    public function checkName(string $name, Zone $domain, ?int $ignoreId = null): void
    {
        if (preg_match('/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?$/', $name) !== 1) {
            throw Fail::with('subdomain_name');
        }
        foreach (preg_split('/\R/', $this->blacklist()) ?: [] as $rule) {
            $rule = mb_trim($rule);
            if ($rule !== '' && @preg_match('/'.str_replace('/', '\/', $rule).'/i', $name) === 1) {
                throw Fail::with('subdomain_blocked');
            }
        }
        $taken = Subdomain::query()->where('domain_id', $domain->id)->where('name', $name)
            ->when($ignoreId !== null, fn ($query) => $query->where('id', '!=', $ignoreId))->exists();
        if ($taken) {
            throw Fail::with('subdomain_taken');
        }
    }

    /** @throws DisplayException */
    public function create(Server $server, Zone $domain, string $name, ?Allocation $allocation, ?string $notes): Subdomain
    {
        if (! $domain->available) {
            throw Fail::with('zone_unavailable');
        }
        $limit = $this->limitFor($server);
        if (Subdomain::query()->where('server_id', $server->id)->count() >= $limit) {
            throw Fail::with($limit === 0 ? 'subdomain_none' : 'subdomain_limit', ['max' => $limit]);
        }
        $name = mb_strtolower(mb_trim($name));
        $this->checkName($name, $domain);

        $subdomain = new Subdomain([
            'server_id' => $server->id,
            'domain_id' => $domain->id,
            'name' => $name,
            'allocation_id' => $allocation?->id,
            'notes' => $notes !== null ? mb_substr($notes, 0, 191) : null,
        ]);
        $subdomain->setRelation('domain', $domain);
        $subdomain->setRelation('server', $server);
        $subdomain->records = $allocation ? $this->publish($subdomain, $allocation) : [];
        $subdomain->save();

        return $subdomain;
    }

    /**
     * Points the subdomain at another allocation (or at none): the old records are removed, the new ones made.
     *
     * @throws DisplayException
     */
    public function reassign(Subdomain $subdomain, ?Allocation $allocation): void
    {
        $this->unpublish($subdomain);
        $subdomain->records = [];
        $subdomain->allocation_id = $allocation?->id;
        $subdomain->save();
        if ($allocation) {
            $subdomain->records = $this->publish($subdomain, $allocation);
            $subdomain->save();
        }
    }

    /** @throws DisplayException */
    public function delete(Subdomain $subdomain, bool $force = false): void
    {
        try {
            $this->unpublish($subdomain);
        } catch (DisplayException $exception) {
            if (! $force) {
                throw $exception;
            }
        }
        $subdomain->delete();
    }

    /**
     * Makes the records of a subdomain from the templates. If one fails, the ones already made are removed.
     *
     * @return list<array<string, mixed>>
     *
     * @throws DisplayException
     */
    private function publish(Subdomain $subdomain, Allocation $allocation): array
    {
        $client = new DnsClient($subdomain->domain);
        $made = [];
        try {
            foreach ($this->build($subdomain, $allocation) as $record) {
                $made[] = $client->create($record);
            }
        } catch (DisplayException|ConnectionException $exception) {
            foreach ($made as $record) {
                try {
                    $client->delete($record);
                } catch (Throwable) {
                    // Best effort: the error that matters is the first one.
                }
            }
            throw $exception instanceof DisplayException ? $exception : Fail::with('dns_unreachable');
        }

        return $made;
    }

    /** @throws DisplayException */
    private function unpublish(Subdomain $subdomain): void
    {
        $records = $subdomain->records ?? [];
        if ($records === [] || $subdomain->domain === null) {
            return;
        }
        $client = new DnsClient($subdomain->domain);
        try {
            foreach ($records as $record) {
                $client->delete($record);
            }
        } catch (ConnectionException) {
            throw Fail::with('dns_unreachable');
        }
    }

    /**
     * The records for a subdomain pointed at an allocation, from the templates.
     *
     * @return list<array<string, mixed>>
     *
     * @throws DisplayException
     */
    public function build(Subdomain $subdomain, Allocation $allocation): array
    {
        $domain = (string) $subdomain->domain?->domain;
        $fqdn = $subdomain->name.'.'.$domain;
        [$addressType, $address] = $this->address($allocation);
        $server = $subdomain->server;
        $vars = [
            '{name}' => $subdomain->name,
            '{domain}' => $domain,
            '{fqdn}' => $fqdn,
            '{ip}' => $address,
            '{port}' => (string) $allocation->port,
            '{server}' => (string) ($server->uuidShort ?? ''),
            '{server_name}' => (string) preg_replace('/[^a-z0-9-]/', '-', mb_strtolower((string) ($server->name ?? ''))),
        ];
        $fill = fn (string $value): string => strtr($value, $vars);
        $absolute = function (string $relative) use ($domain): string {
            $relative = mb_trim($relative, '.');

            return ($relative === '' || $relative === '@') ? $domain : (str_ends_with($relative, '.'.$domain) || $relative === $domain ? $relative : $relative.'.'.$domain);
        };

        $records = [];
        foreach ($this->templates() as $template) {
            $name = $absolute($fill((string) $template['name']));
            switch ($template['type']) {
                case 'address':
                    $records[] = ['type' => $addressType, 'name' => $name, 'content' => $address, 'ttl' => $template['ttl'], 'proxied' => $template['proxied'] ?? false];
                    break;
                case 'CNAME':
                case 'TXT':
                    $records[] = ['type' => $template['type'], 'name' => $name, 'content' => $fill((string) ($template['content'] ?? '')), 'ttl' => $template['ttl'], 'proxied' => $template['proxied'] ?? false];
                    break;
                case 'SRV':
                    $records[] = [
                        'type' => 'SRV',
                        'name' => $template['service'].'.'.$template['protocol'].'.'.$name,
                        'ttl' => $template['ttl'],
                        'priority' => $template['priority'],
                        'weight' => $template['weight'],
                        'port' => (int) $fill((string) $template['port']),
                        'target' => $absolute($fill((string) $template['target'])),
                    ];
                    break;
            }
        }

        return $records;
    }

    /**
     * Where the address record points: the public IP of the allocation (A or AAAA), or else a name (CNAME): the alias
     * of the allocation, or the address of its node.
     *
     * @return array{0: string, 1: string}
     *
     * @throws DisplayException
     */
    public function address(Allocation $allocation): array
    {
        $public = FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE;
        foreach ([$allocation->ip_alias, $allocation->ip, $allocation->node?->fqdn] as $candidate) {
            $candidate = mb_trim((string) $candidate);
            if ($candidate === '') {
                continue;
            }
            if (filter_var($candidate, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | $public)) {
                return ['A', $candidate];
            }
            if (filter_var($candidate, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 | $public)) {
                return ['AAAA', $candidate];
            }
            if (! filter_var($candidate, FILTER_VALIDATE_IP) && preg_match('/^(?=.{1,253}$)([a-z0-9-]+\.)+[a-z]{2,}$/i', $candidate)) {
                return ['CNAME', mb_strtolower($candidate)];
            }
        }

        throw Fail::with('no_public_address');
    }
}
