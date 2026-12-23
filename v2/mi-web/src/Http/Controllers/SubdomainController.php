<?php

declare(strict_types=1);

namespace ModernIndigo\Web\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use ModernIndigo\Web\Models\CustomDomain;
use ModernIndigo\Web\Models\Subdomain;
use ModernIndigo\Web\Models\Zone;
use ModernIndigo\Web\Services\CustomDomainService;
use ModernIndigo\Web\Services\SubdomainService;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Server;

/**
 * The "Domains" page of a server: subdomains under the domains of the panel, made at once at the DNS provider, and the
 * own domains of the person, with the records to create and a check that they lead to the server.
 */
class SubdomainController
{
    use Guards;

    public function __construct(private readonly SubdomainService $service, private readonly CustomDomainService $custom) {}

    public function index(Request $request, Server $server): JsonResponse
    {
        $this->allow($request, $server, 'allocation.read');

        return new JsonResponse($this->payload($server));
    }

    public function store(Request $request, Server $server): JsonResponse
    {
        $this->allow($request, $server, 'allocation.create');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:63'],
            'domain_id' => ['required', 'integer'],
            'allocation_id' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:191'],
        ]);
        $zone = Zone::query()->where('available', true)->findOrFail($data['domain_id']);
        $subdomain = $this->service->create($server, $zone, $data['name'], $this->allocation($server, $data['allocation_id'] ?? null), $data['notes'] ?? null);
        Activity::event('server:subdomain.create')->subject($server)->property(['subdomain' => $subdomain->fqdn()])->log();

        return new JsonResponse($this->payload($server));
    }

    public function update(Request $request, Server $server, int $subdomain): JsonResponse
    {
        $this->allow($request, $server, 'allocation.update');
        $data = $request->validate(['allocation_id' => ['sometimes', 'nullable', 'integer'], 'notes' => ['sometimes', 'nullable', 'string', 'max:191']]);
        $model = Subdomain::query()->with('domain')->where('server_id', $server->id)->findOrFail($subdomain);
        $model->setRelation('server', $server);

        if (array_key_exists('allocation_id', $data) && (int) ($data['allocation_id'] ?? 0) !== (int) $model->allocation_id) {
            $this->service->reassign($model, $this->allocation($server, $data['allocation_id']));
            Activity::event('server:subdomain.update')->subject($server)->property(['subdomain' => $model->fqdn()])->log();
        }
        if (array_key_exists('notes', $data)) {
            $model->forceFill(['notes' => $data['notes']])->save();
        }

        return new JsonResponse($this->payload($server));
    }

    public function delete(Request $request, Server $server, int $subdomain): JsonResponse
    {
        $this->allow($request, $server, 'allocation.delete');
        $model = Subdomain::query()->with('domain')->where('server_id', $server->id)->findOrFail($subdomain);
        $this->service->delete($model);
        Activity::event('server:subdomain.delete')->subject($server)->property(['subdomain' => $model->fqdn()])->log();

        return new JsonResponse($this->payload($server));
    }

    public function storeCustom(Request $request, Server $server): JsonResponse
    {
        $this->allow($request, $server, 'allocation.create');
        $data = $request->validate([
            'hostname' => ['required', 'string', 'max:191'],
            'allocation_id' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:191'],
        ]);
        $domain = $this->custom->create($server, $data['hostname'], $this->allocation($server, $data['allocation_id'] ?? null), $data['notes'] ?? null);
        Activity::event('server:subdomain.custom-add')->subject($server)->property(['domain' => $domain->hostname])->log();

        return new JsonResponse($this->payload($server));
    }

    public function updateCustom(Request $request, Server $server, int $custom): JsonResponse
    {
        $this->allow($request, $server, 'allocation.update');
        $data = $request->validate(['allocation_id' => ['sometimes', 'nullable', 'integer'], 'notes' => ['sometimes', 'nullable', 'string', 'max:191']]);
        $model = CustomDomain::query()->where('server_id', $server->id)->findOrFail($custom);
        if (array_key_exists('allocation_id', $data)) {
            $model->allocation_id = $this->allocation($server, $data['allocation_id'])?->id;
            $model->save();
            $this->custom->verify($model->load('allocation.node'));
        }
        if (array_key_exists('notes', $data)) {
            $model->forceFill(['notes' => $data['notes']])->save();
        }

        return new JsonResponse($this->payload($server));
    }

    public function verifyCustom(Request $request, Server $server, int $custom): JsonResponse
    {
        $this->allow($request, $server, 'allocation.read');
        $this->custom->verify(CustomDomain::query()->with('allocation.node')->where('server_id', $server->id)->findOrFail($custom));

        return new JsonResponse($this->payload($server));
    }

    public function deleteCustom(Request $request, Server $server, int $custom): JsonResponse
    {
        $this->allow($request, $server, 'allocation.delete');
        $model = CustomDomain::query()->where('server_id', $server->id)->findOrFail($custom);
        $model->delete();
        Activity::event('server:subdomain.custom-remove')->subject($server)->property(['domain' => $model->hostname])->log();

        return new JsonResponse($this->payload($server));
    }

    /** @return array<string, mixed> */
    private function payload(Server $server): array
    {
        $subdomains = Subdomain::query()->with('domain')->where('server_id', $server->id)->orderBy('id')->get();

        return [
            'limit' => $this->service->limitFor($server),
            'used' => $subdomains->count(),
            'domains' => Zone::query()->where('available', true)->orderBy('domain')->get()
                ->map(fn (Zone $zone): array => ['id' => $zone->id, 'domain' => $zone->domain])->values(),
            'allocations' => Allocation::query()->where('server_id', $server->id)->orderBy('port')->get()
                ->map(fn (Allocation $allocation): array => [
                    'id' => $allocation->id,
                    'address' => $allocation->alias.':'.$allocation->port,
                    'primary' => $allocation->id === $server->allocation_id,
                ])->values(),
            'custom' => [
                'enabled' => $this->custom->enabled(),
                'max' => CustomDomainService::MAX_PER_SERVER,
                'data' => CustomDomain::query()->with('allocation.node')->where('server_id', $server->id)->orderBy('id')->get()
                    ->map(fn (CustomDomain $domain): array => [
                        'id' => $domain->id,
                        'hostname' => $domain->hostname,
                        'allocation_id' => $domain->allocation_id,
                        'notes' => $domain->notes,
                        'verified' => $domain->verified_at !== null,
                        'records' => $this->custom->records($domain),
                    ])->values(),
            ],
            'data' => $subdomains->map(fn (Subdomain $subdomain): array => [
                'id' => $subdomain->id,
                'name' => $subdomain->name,
                'domain' => $subdomain->domain->domain ?? '',
                'fqdn' => $subdomain->fqdn(),
                'allocation_id' => $subdomain->allocation_id,
                'notes' => $subdomain->notes,
                'records' => count($subdomain->records ?? []),
            ])->values(),
        ];
    }
}
