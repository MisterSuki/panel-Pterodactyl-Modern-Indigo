<?php

declare(strict_types=1);

namespace ModernIndigo\Web\Services;

use ModernIndigo\Web\Models\CustomDomain;
use ModernIndigo\Web\Models\Zone;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Server;

/**
 * The own domains of the servers. The person creates the records in their own DNS; the panel tells them which ones
 * (pointing at the address of the server) and checks with a DNS lookup that the name really leads to the server.
 */
class CustomDomainService
{
    public const int MAX_PER_SERVER = 10;

    public function __construct(
        private readonly WebSettings $settings,
        private readonly SubdomainService $subdomains,
        private readonly Resolver $resolver,
    ) {}

    public function enabled(): bool
    {
        return $this->settings->bool('custom_domains');
    }

    public function setEnabled(bool $enabled): void
    {
        $this->settings->set('custom_domains', $enabled ? '1' : '0');
    }

    /** @throws DisplayException */
    public function create(Server $server, string $hostname, ?Allocation $allocation, ?string $notes): CustomDomain
    {
        if (! $this->enabled()) {
            throw Fail::with('custom_disabled');
        }
        if (CustomDomain::query()->where('server_id', $server->id)->count() >= self::MAX_PER_SERVER) {
            throw Fail::with('custom_limit');
        }
        $hostname = $this->checkHostname($hostname);

        $domain = CustomDomain::query()->create([
            'server_id' => $server->id,
            'hostname' => $hostname,
            'allocation_id' => $allocation?->id,
            'notes' => $notes !== null ? mb_substr($notes, 0, 191) : null,
        ]);
        $this->verify($domain);

        return $domain;
    }

    /**
     * A full name such as play.example.com, not already used, and not under a domain of the panel (those are offered as
     * subdomains instead, so nobody can take a name of the panel).
     *
     * @throws DisplayException
     */
    public function checkHostname(string $hostname, ?int $ignoreId = null): string
    {
        $hostname = mb_strtolower(mb_trim(mb_rtrim(mb_trim($hostname), '.')));
        if (preg_match('/^(?=.{4,191}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $hostname) !== 1) {
            throw Fail::with('hostname');
        }
        $panel = mb_strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        if ($panel !== '' && ($hostname === $panel || str_ends_with($panel, '.'.$hostname))) {
            throw Fail::with('hostname_panel');
        }
        foreach (Zone::query()->pluck('domain') as $zone) {
            if ($hostname === $zone || str_ends_with($hostname, '.'.$zone)) {
                throw Fail::with('hostname_zone');
            }
        }
        $taken = CustomDomain::query()->where('hostname', $hostname)
            ->when($ignoreId !== null, fn ($query) => $query->where('id', '!=', $ignoreId))->exists();
        if ($taken) {
            throw Fail::with('hostname_taken');
        }

        return $hostname;
    }

    /**
     * The records the person must create for the name to lead to the server: the address (A, AAAA or CNAME) and,
     * when the administration makes SRV records for its subdomains, the same SRV records.
     *
     * @return list<array{type: string, name: string, content: string}>
     */
    public function records(CustomDomain $domain): array
    {
        $allocation = $domain->allocation;
        if (! $allocation instanceof Allocation) {
            return [];
        }
        try {
            [$type, $address] = $this->subdomains->address($allocation);
        } catch (DisplayException) {
            return [];
        }

        $records = [['type' => $type, 'name' => $domain->hostname, 'content' => $address]];
        foreach ($this->subdomains->templates() as $template) {
            if ($template['type'] !== 'SRV') {
                continue;
            }
            $records[] = [
                'type' => 'SRV',
                'name' => $template['service'].'.'.$template['protocol'].'.'.$domain->hostname,
                'content' => sprintf('%d %d %d %s', $template['priority'], $template['weight'], $allocation->port, $domain->hostname),
            ];
        }

        return $records;
    }

    /** Looks the name up in the DNS and keeps whether it leads to the address of the server. */
    public function verify(CustomDomain $domain): bool
    {
        $ok = false;
        $records = $this->records($domain);
        if ($records !== []) {
            ['type' => $type, 'content' => $expected] = $records[0];
            $found = $this->resolver->addressesOf($domain->hostname);
            $wanted = $type === 'CNAME' ? $this->resolver->addressesOf($expected) : [$expected];
            $ok = $found !== [] && array_intersect(array_map('mb_strtolower', $found), array_map('mb_strtolower', $wanted)) !== [];
        }
        $domain->forceFill(['verified_at' => $ok ? now() : null])->save();

        return $ok;
    }
}
