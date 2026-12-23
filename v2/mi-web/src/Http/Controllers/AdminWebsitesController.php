<?php

declare(strict_types=1);

namespace ModernIndigo\Web\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use ModernIndigo\Web\Models\WebDomain;
use ModernIndigo\Web\Services\Fail;
use ModernIndigo\Web\Services\WebHostingService;
use ModernIndigo\Web\Services\WebsiteService;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\User;

/** The websites: their eggs, the web agent of each node, every domain and its certificate, and making a site. */
class AdminWebsitesController
{
    public function __construct(private readonly WebHostingService $web, private readonly WebsiteService $sites) {}

    public function index(): JsonResponse
    {
        return new JsonResponse([
            'eggs' => $this->sites->kinds()->map(fn ($egg): array => ['id' => $egg->id, 'name' => $egg->name])->values(),
            'email' => $this->web->acmeEmail(),
            'max_domains' => $this->web->maxDomains(),
            'nodes' => Node::query()->orderBy('name')->get()->map(fn (Node $node): array => [
                'id' => $node->id,
                'name' => $node->name,
                'fqdn' => $node->fqdn,
                'agent' => $this->web->agentOf($node),
            ]),
            'domains' => WebDomain::query()->with(['server:id,name,uuidShort', 'custom'])->orderBy('hostname')->limit(500)->get()->map(fn (WebDomain $domain): array => [
                'id' => $domain->id,
                'hostname' => $domain->hostname,
                'server' => $domain->server?->name,
                'identifier' => $domain->server?->uuidShort,
                'own' => $domain->custom_domain_id !== null,
                'ready' => $domain->ready(),
                'ssl' => $domain->ssl_status,
                'ssl_error' => $domain->ssl_error,
            ]),
        ]);
    }

    public function installEggs(): JsonResponse
    {
        return new JsonResponse(['names' => $this->sites->installEggs()]);
    }

    public function settings(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['nullable', 'email', 'max:191'], 'max_domains' => ['required', 'integer', 'min:1', 'max:50']]);
        $this->web->saveSettings((string) ($data['email'] ?? ''), (int) $data['max_domains']);

        return $this->index();
    }

    /** A website for someone, found by their email or username. Sizes come in MB. */
    public function create(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'user' => ['required', 'string', 'max:191'],
            'memory' => ['required', 'integer', 'min:64', 'max:1048576'],
            'disk' => ['required', 'integer', 'min:64', 'max:1048576'],
            'cpu' => ['required', 'integer', 'min:0', 'max:10000'],
            'node_id' => ['nullable', 'integer', 'exists:nodes,id'],
        ]);
        $owner = User::query()->where('email', $data['user'])->orWhere('username', $data['user'])->first();
        if (! $owner instanceof User) {
            throw Fail::with('user_not_found');
        }
        $server = $this->sites->create($owner, $data['name'], (int) $data['memory'], (int) $data['disk'], (int) $data['cpu'], isset($data['node_id']) ? (int) $data['node_id'] : null);

        return new JsonResponse(['id' => $server->id, 'identifier' => $server->uuidShort, 'owner' => $owner->username], 201);
    }
}
