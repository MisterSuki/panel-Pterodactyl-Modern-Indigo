<?php

declare(strict_types=1);

namespace ModernIndigo\Web\Http\Controllers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use ModernIndigo\Web\Models\CustomDomain;
use ModernIndigo\Web\Models\ServerLimit;
use ModernIndigo\Web\Models\Subdomain;
use ModernIndigo\Web\Models\Zone;
use ModernIndigo\Web\Services\CustomDomainService;
use ModernIndigo\Web\Services\DnsClient;
use ModernIndigo\Web\Services\Fail;
use ModernIndigo\Web\Services\SubdomainService;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Models\Server;

/**
 * The domains of the panel and their DNS providers, the rules of the subdomains, and every subdomain and own domain of
 * the servers. The keys of a provider are never sent back: the page only learns which ones are set.
 */
class AdminDomainsController
{
    public function __construct(private readonly SubdomainService $service, private readonly CustomDomainService $custom) {}

    public function index(): JsonResponse
    {
        return new JsonResponse([
            'zones' => Zone::query()->withCount('subdomains')->orderBy('domain')->get()->map(fn (Zone $zone): array => [
                'id' => $zone->id,
                'domain' => $zone->domain,
                'provider' => $zone->provider,
                'available' => $zone->available,
                'subdomains' => (int) $zone->getAttribute('subdomains_count'),
                'set' => array_keys(array_filter($zone->secrets(), fn ($value): bool => $value !== '')),
            ]),
            'providers' => collect(Zone::PROVIDERS)->map(fn (string $name, string $id): array => ['id' => $id, 'name' => $name, 'fields' => Zone::FIELDS[$id]])->values(),
            'blacklist' => $this->service->blacklist(),
            'templates' => $this->service->templates(),
            'default_limit' => $this->service->defaultLimit(),
            'custom_domains' => $this->custom->enabled(),
            'limits' => ServerLimit::query()->get()->map(fn (ServerLimit $limit): array => [
                'server_id' => $limit->server_id,
                'name' => Server::query()->whereKey($limit->server_id)->value('name'),
                'limit' => $limit->subdomain_limit,
            ]),
            'subdomains' => Subdomain::query()->with(['domain', 'server:id,name,uuidShort'])->latest()->limit(200)->get()->map(fn (Subdomain $subdomain): array => [
                'id' => $subdomain->id,
                'fqdn' => $subdomain->fqdn(),
                'server' => $subdomain->server?->name,
                'records' => count($subdomain->records ?? []),
            ]),
            'custom' => CustomDomain::query()->with('server:id,name')->latest()->limit(200)->get()->map(fn (CustomDomain $domain): array => [
                'id' => $domain->id,
                'hostname' => $domain->hostname,
                'server' => $domain->server?->name,
                'verified' => $domain->verified_at !== null,
            ]),
        ]);
    }

    public function storeZone(Request $request): JsonResponse
    {
        $data = $this->validated($request, true);
        $zone = new Zone(['domain' => $data['domain'], 'provider' => $data['provider'], 'available' => $request->boolean('available', true)]);
        $zone->setSecrets($this->secrets($request, $data['provider'], []));
        $this->test($zone);
        $zone->save();

        return $this->index();
    }

    public function updateZone(Request $request, int $zone): JsonResponse
    {
        $model = Zone::query()->findOrFail($zone);
        $data = $this->validated($request, false);
        $model->available = $request->boolean('available', $model->available);
        if ($data['provider'] !== $model->provider) {
            $model->provider = $data['provider'];
            $model->zone_id = null;
            $model->setSecrets($this->secrets($request, $data['provider'], []));
        } else {
            $model->setSecrets($this->secrets($request, $data['provider'], $model->secrets()));
        }
        $this->test($model);
        $model->save();

        return $this->index();
    }

    public function toggleZone(int $zone): JsonResponse
    {
        $model = Zone::query()->findOrFail($zone);
        $model->forceFill(['available' => ! $model->available])->save();

        return $this->index();
    }

    public function testZone(int $zone): JsonResponse
    {
        $this->test(Zone::query()->findOrFail($zone));

        return new JsonResponse(['ok' => true]);
    }

    public function deleteZone(int $zone): JsonResponse
    {
        $model = Zone::query()->findOrFail($zone);
        if ($model->subdomains()->exists()) {
            throw Fail::with('zone_in_use');
        }
        $model->delete();

        return $this->index();
    }

    public function settings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'blacklist' => ['nullable', 'string', 'max:10000'],
            'templates' => ['present', 'array', 'max:10'],
            'default_limit' => ['required', 'integer', 'min:0', 'max:100'],
            'custom_domains' => ['required', 'boolean'],
        ]);
        $this->service->saveSettings((string) ($data['blacklist'] ?? ''), $data['templates'], (int) $data['default_limit']);
        $this->custom->setEnabled((bool) $data['custom_domains']);

        return $this->index();
    }

    /** The limit of one server, found by its id, its short id or its name; empty gives it back the default. */
    public function serverLimit(Request $request): JsonResponse
    {
        $data = $request->validate(['server' => ['required', 'string', 'max:191'], 'limit' => ['nullable', 'integer', 'min:0', 'max:100']]);
        $server = Server::query()->where('uuidShort', $data['server'])->orWhere('uuid', $data['server'])->orWhere('name', $data['server'])
            ->when(ctype_digit($data['server']), fn ($query) => $query->orWhere('id', (int) $data['server']))->first();
        if (! $server instanceof Server) {
            throw Fail::with('server_not_found');
        }
        $this->service->setLimit($server, isset($data['limit']) ? (int) $data['limit'] : null);

        return $this->index();
    }

    /** With force, a subdomain the provider cannot remove is still removed from the panel. */
    public function deleteSubdomain(Request $request, int $subdomain): JsonResponse
    {
        $this->service->delete(Subdomain::query()->with('domain')->findOrFail($subdomain), $request->boolean('force'));

        return $this->index();
    }

    public function deleteCustom(int $custom): JsonResponse
    {
        CustomDomain::query()->findOrFail($custom)->delete();

        return $this->index();
    }

    /** @return array{domain: string, provider: string} */
    private function validated(Request $request, bool $creating): array
    {
        $data = $request->validate([
            'domain' => $creating
                ? ['required', 'string', 'max:191', 'regex:/^(?=.{1,191}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/i', 'unique:subdomain_domains,domain']
                : ['nullable'],
            'provider' => ['required', 'string', Rule::in(array_keys(Zone::PROVIDERS))],
            'token' => ['nullable', 'string', 'max:500'],
            'key' => ['nullable', 'string', 'max:500'],
            'url' => ['nullable', 'url', 'max:500'],
            'server' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9._-]+$/'],
        ]);

        return ['domain' => mb_strtolower(mb_trim((string) ($data['domain'] ?? ''))), 'provider' => (string) $data['provider']];
    }

    /**
     * The keys of the provider: a field left empty keeps the key already set.
     *
     * @param  array<string, string>  $current
     * @return array<string, string>
     */
    private function secrets(Request $request, string $provider, array $current): array
    {
        $secrets = [];
        foreach (Zone::FIELDS[$provider] ?? [] as $field) {
            $value = mb_trim((string) $request->input($field, ''));
            $secrets[$field] = $value !== '' ? $value : ($current[$field] ?? '');
        }

        return $secrets;
    }

    /** @throws DisplayException */
    private function test(Zone $zone): void
    {
        try {
            (new DnsClient($zone))->test();
        } catch (ConnectionException) {
            throw Fail::with('dns_unreachable');
        }
    }
}
