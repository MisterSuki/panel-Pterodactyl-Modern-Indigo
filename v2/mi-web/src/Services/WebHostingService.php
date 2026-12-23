<?php

declare(strict_types=1);

namespace ModernIndigo\Web\Services;

use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Support\Collection;
use ModernIndigo\Web\Models\CustomDomain;
use ModernIndigo\Web\Models\WebDomain;
use ModernIndigo\Web\Models\Zone;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;

/**
 * The domains of the websites, and what the web agent of a node needs: which domain goes to which container.
 *
 * A website is a server made from an egg that has the "web" feature. The visitors never see its port: the agent sends
 * the domain (ports 80 and 443 of the machine) to the port of the container, and closes that port to the outside.
 */
class WebHostingService
{
    public const string FEATURE = 'web';

    /** The number of domains of one site, unless the administration sets another. The www. of a domain is free. */
    public const int MAX_DOMAINS = 1;

    private const int AGENT_SECONDS = 180;

    public function __construct(
        private readonly CacheRepository $cache,
        private readonly WebSettings $settings,
        private readonly CustomDomainService $custom,
        private readonly SubdomainService $subdomains,
        private readonly Resolver $resolver,
    ) {}

    public static function isWebsite(Server $server): bool
    {
        return in_array(self::FEATURE, (array) $server->egg?->inherit_features, true);
    }

    public function acmeEmail(): string
    {
        return (string) $this->settings->get('acme_email', '');
    }

    public function maxDomains(): int
    {
        return $this->settings->int('web_max_domains', self::MAX_DOMAINS, 1, 50);
    }

    public function saveSettings(string $email, int $maxDomains): void
    {
        $this->settings->set('acme_email', mb_trim($email));
        $this->settings->set('web_max_domains', (string) max(1, min(50, $maxDomains)));
    }

    /**
     * An own domain of a site: checked like every own domain of the panel; its DNS must lead to the machine of the
     * server before anything is done with it.
     *
     * @throws DisplayException
     */
    public function addOwnDomain(Server $server, string $hostname): WebDomain
    {
        $this->checkRoom($server);
        $hostname = $this->custom->checkHostname($hostname);
        $this->refuseNodeName($hostname);

        $custom = CustomDomain::query()->create(['server_id' => $server->id, 'hostname' => $hostname, 'allocation_id' => $server->allocation_id]);
        $domain = WebDomain::query()->create(['server_id' => $server->id, 'hostname' => $hostname, 'custom_domain_id' => $custom->id]);
        $this->check($domain);

        return $domain;
    }

    /**
     * A subdomain of a domain of the panel: its DNS record is made by the panel, so it works right away.
     *
     * @throws DisplayException
     */
    public function addSubdomain(Server $server, Zone $zone, string $name): WebDomain
    {
        $this->checkRoom($server);
        $subdomain = $this->subdomains->create($server, $zone, $name, $server->allocation, null);

        return WebDomain::query()->create(['server_id' => $server->id, 'hostname' => $subdomain->fqdn(), 'subdomain_id' => $subdomain->id]);
    }

    /** Looks again at the DNS of a domain: the name itself, and whether www. leads to the same place. */
    public function check(WebDomain $domain): bool
    {
        $domain->loadMissing('custom.allocation.node');
        if ($domain->custom === null) {
            return true;
        }
        $ok = $this->custom->verify($domain->custom);
        $domain->setRelation('custom', $domain->custom->refresh());

        $www = false;
        if ($ok) {
            $wanted = $this->resolver->addressesOf($domain->hostname);
            $www = array_intersect($this->resolver->addressesOf('www.'.$domain->hostname), $wanted) !== [];
        }
        if ($www !== $domain->www) {
            $domain->forceFill(['www' => $www, 'ssl_status' => WebDomain::SSL_PENDING, 'ssl_error' => null])->save();
        }

        return $ok;
    }

    /** What is wrong with the DNS of a domain that does not lead to the server, said so the person can fix it. */
    public function dnsProblem(WebDomain $domain): string
    {
        $found = $this->resolver->addressesOf($domain->hostname);
        $wanted = $this->records($domain)[0]['content'] ?? '';

        return Fail::text($found === [] ? 'dns_missing' : 'dns_elsewhere', [
            'name' => $domain->hostname,
            'found' => implode(', ', $found),
            'wanted' => $wanted,
        ]);
    }

    /** The temporary address of a site, while no domain leads to it: its port is only closed once it has one. */
    public function previewUrl(Server $server): ?string
    {
        if ($this->primaryUrl($server) !== null || ! $server->allocation instanceof Allocation) {
            return null;
        }
        try {
            [, $address] = $this->subdomains->address($server->allocation);
        } catch (DisplayException) {
            return null;
        }

        return 'http://'.(str_contains($address, ':') ? "[{$address}]" : $address).':'.$server->allocation->port;
    }

    /** @throws DisplayException */
    public function remove(WebDomain $domain): void
    {
        $domain->loadMissing(['subdomain.domain', 'custom']);
        // The row of the domain goes with what it comes from.
        if ($domain->subdomain !== null) {
            $this->subdomains->delete($domain->subdomain);
        } elseif ($domain->custom !== null) {
            $domain->custom->delete();
        }
        $domain->delete();
    }

    /**
     * What to create in the DNS of an own domain. www is the same record as the name itself: two identical lines are
     * simpler for a person than a CNAME.
     *
     * @return list<array{type: string, name: string, content: string}>
     */
    public function records(WebDomain $domain): array
    {
        if ($domain->custom === null) {
            return [];
        }
        $address = $this->custom->records($domain->custom)[0] ?? null;

        return $address === null ? [] : [$address, ['name' => 'www.'.$domain->hostname] + $address];
    }

    /** The address of the site: its best domain, or none while it has none that works. */
    public function primaryUrl(Server $server): ?string
    {
        $domains = WebDomain::query()->with('custom')->where('server_id', $server->id)->orderBy('id')->get()
            ->filter(fn (WebDomain $domain): bool => $domain->ready());
        $domain = $domains->firstWhere('ssl_status', WebDomain::SSL_ACTIVE) ?? $domains->first();

        return $domain?->url();
    }

    /**
     * Everything the web agent of a node has to know.
     *
     * @return array<string, mixed>
     */
    public function feed(Node $node): array
    {
        $domains = WebDomain::query()
            ->with(['custom', 'server.allocation'])
            ->whereHas('server', fn ($query) => $query->where('node_id', $node->id))
            ->get()
            ->filter(fn (WebDomain $domain): bool => $domain->ready() && $domain->server?->allocation !== null);

        return [
            'ok' => true,
            'email' => $this->acmeEmail(),
            'sites' => $domains->map(fn (WebDomain $domain): array => [
                'hostname' => $domain->hostname,
                'aliases' => $domain->www ? ['www.'.$domain->hostname] : [],
                'upstream' => $this->upstream($domain->server->allocation),
                'max_body' => $this->maxBody($domain->server),
                'suspended' => $domain->server->status !== null,
            ])->values()->all(),
            // Once a site has its domain, nobody goes through its port any more.
            'hidden_ports' => $domains->map(fn (WebDomain $domain): int => (int) $domain->server->allocation->port)->unique()->values()->all(),
        ];
    }

    /**
     * What the agent found out. Only the domains of its own node can be touched.
     *
     * @param  array<int, array{hostname?: string, ssl?: string, error?: string|null}>  $reports
     */
    public function saveReport(Node $node, array $reports, string $version): void
    {
        $this->cache->put('mi-web:agent:'.$node->id, ['at' => time(), 'version' => mb_substr($version, 0, 16)], 86400);

        $domains = WebDomain::query()->whereHas('server', fn ($query) => $query->where('node_id', $node->id))->get()->keyBy('hostname');
        foreach ($reports as $report) {
            $domain = $domains[(string) ($report['hostname'] ?? '')] ?? null;
            $status = (string) ($report['ssl'] ?? '');
            if (! $domain instanceof WebDomain || ! in_array($status, [WebDomain::SSL_PENDING, WebDomain::SSL_ACTIVE, WebDomain::SSL_FAILED], true)) {
                continue;
            }
            $error = isset($report['error']) ? mb_substr((string) $report['error'], 0, 500) : null;
            if ($domain->ssl_status !== $status || $domain->ssl_error !== $error) {
                $domain->forceFill(['ssl_status' => $status, 'ssl_error' => $error])->save();
            }
        }
    }

    /** @return array{at: int, version: string, online: bool}|null */
    public function agentOf(Node $node): ?array
    {
        $agent = $this->cache->get('mi-web:agent:'.$node->id);

        return is_array($agent) ? $agent + ['online' => time() - (int) $agent['at'] < self::AGENT_SECONDS] : null;
    }

    /** @return Collection<int, WebDomain> */
    public function domainsOf(Server $server): Collection
    {
        return WebDomain::query()->with('custom.allocation.node')->where('server_id', $server->id)->orderBy('id')->get()->toBase();
    }

    /** @throws DisplayException */
    private function checkRoom(Server $server): void
    {
        $max = $this->maxDomains();
        if (WebDomain::query()->where('server_id', $server->id)->count() >= $max) {
            throw Fail::with($max === 1 ? 'site_one_domain' : 'site_domain_limit', ['max' => $max]);
        }
    }

    /**
     * A site must not take the address of a node: the agent would put it in front of Wings.
     *
     * @throws DisplayException
     */
    private function refuseNodeName(string $hostname): void
    {
        foreach (Node::query()->pluck('fqdn') as $fqdn) {
            if (mb_strtolower((string) $fqdn) === $hostname) {
                throw Fail::with('hostname_node');
            }
        }
    }

    private function upstream(Allocation $allocation): string
    {
        $ip = in_array($allocation->ip, ['0.0.0.0', '::'], true) ? '127.0.0.1' : $allocation->ip;

        return $ip.':'.$allocation->port;
    }

    /** The largest request of the site: what the site itself accepts, so the machine does not refuse it first. */
    private function maxBody(Server $server): int
    {
        $value = $server->variables()->where('env_variable', 'UPLOAD_MAX_MB')->first();
        $size = (int) ($value?->getAttribute('server_value') ?? $value?->getAttribute('default_value') ?? 0);

        return $size > 0 ? min($size + 1, 10240) : 256;
    }
}
