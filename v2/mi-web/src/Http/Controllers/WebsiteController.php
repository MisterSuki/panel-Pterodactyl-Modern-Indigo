<?php

declare(strict_types=1);

namespace ModernIndigo\Web\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use ModernIndigo\Web\Models\Subdomain;
use ModernIndigo\Web\Models\WebDomain;
use ModernIndigo\Web\Models\Zone;
use ModernIndigo\Web\Services\Fail;
use ModernIndigo\Web\Services\SubdomainService;
use ModernIndigo\Web\Services\WebHostingService;
use ModernIndigo\Web\Services\WebInstaller;
use ModernIndigo\Web\Services\WebsiteMonitorService;
use ModernIndigo\Web\Services\WebsiteService;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Server;

/**
 * The "Website" page of a site: its domains and their certificate, its kind and version, the CMS installer and the
 * watch of the site.
 */
class WebsiteController
{
    use Guards;

    public function __construct(
        private readonly WebHostingService $web,
        private readonly WebInstaller $installer,
        private readonly SubdomainService $subdomains,
        private readonly WebsiteService $sites,
    ) {}

    public function index(Request $request, Server $server): JsonResponse
    {
        $this->allow($request, $server, 'allocation.read');
        $this->website($server);

        return new JsonResponse($this->payload($server));
    }

    public function status(Request $request, Server $server): JsonResponse
    {
        $this->allow($request, $server, 'allocation.read');

        return new JsonResponse(['install' => WebInstaller::isPhp($server) ? $this->installer->status($server) : null]);
    }

    public function monitor(Request $request, Server $server): JsonResponse
    {
        $this->allow($request, $server, 'allocation.read');

        return new JsonResponse(app(WebsiteMonitorService::class)->present($server));
    }

    public function addDomain(Request $request, Server $server): JsonResponse
    {
        $this->allow($request, $server, 'allocation.create');
        $this->website($server);
        $data = $request->validate(['hostname' => ['required', 'string', 'max:191']]);
        $domain = $this->web->addOwnDomain($server, $data['hostname']);
        Activity::event('server:subdomain.custom-add')->subject($server)->property(['domain' => $domain->hostname])->log();

        return new JsonResponse($this->payload($server));
    }

    public function addSubdomain(Request $request, Server $server): JsonResponse
    {
        $this->allow($request, $server, 'allocation.create');
        $this->website($server);
        $data = $request->validate(['name' => ['required', 'string', 'max:63'], 'domain_id' => ['required', 'integer']]);
        $zone = Zone::query()->where('available', true)->findOrFail($data['domain_id']);
        $domain = $this->web->addSubdomain($server, $zone, $data['name']);
        Activity::event('server:subdomain.create')->subject($server)->property(['subdomain' => $domain->hostname])->log();

        return new JsonResponse($this->payload($server));
    }

    public function checkDomain(Request $request, Server $server, int $domain): JsonResponse
    {
        $this->allow($request, $server, 'allocation.read');
        $model = WebDomain::query()->with('custom.allocation.node')->where('server_id', $server->id)->findOrFail($domain);
        if (! $this->web->check($model)) {
            throw new \Pterodactyl\Exceptions\DisplayException($this->web->dnsProblem($model));
        }

        return new JsonResponse($this->payload($server));
    }

    public function deleteDomain(Request $request, Server $server, int $domain): JsonResponse
    {
        $this->allow($request, $server, 'allocation.delete');
        $model = WebDomain::query()->where('server_id', $server->id)->findOrFail($domain);
        $this->web->remove($model);
        Activity::event('server:subdomain.custom-remove')->subject($server)->property(['domain' => $model->hostname])->log();

        return new JsonResponse($this->payload($server));
    }

    public function kind(Request $request, Server $server): JsonResponse
    {
        $this->allow($request, $server, 'startup.read');
        $this->website($server);

        return new JsonResponse($this->sites->present($server));
    }

    public function switchKind(Request $request, Server $server): JsonResponse
    {
        $this->allow($request, $server, 'startup.docker-image', 'settings.reinstall');
        $data = $request->validate(['egg' => ['required', 'integer'], 'image' => ['nullable', 'string', 'max:191']]);
        $server = $this->sites->switchKind($server, (int) $data['egg'], $data['image'] ?? null);
        Activity::event('server:web.kind')->subject($server)->property(['kind' => $server->egg?->name, 'image' => $server->image])->log();

        return new JsonResponse($this->sites->present($server));
    }

    public function install(Request $request, Server $server): JsonResponse
    {
        $this->allow($request, $server, 'database.create', 'file.create', 'file.delete');
        $account = (WebInstaller::APPS[(string) $request->input('app')]['account'] ?? false) ? 'required' : 'nullable';
        $data = $request->validate([
            'app' => ['required', 'string', Rule::in(array_keys(WebInstaller::APPS))],
            'title' => [$account, 'string', 'max:100'],
            'admin_user' => [$account, 'string', 'min:3', 'max:40', 'regex:/^[A-Za-z0-9._-]+$/'],
            'admin_password' => [$account, 'string', 'min:12', 'max:100'],
            'admin_email' => [$account, 'email', 'max:191'],
            'locale' => ['required', 'string', Rule::in(WebInstaller::LOCALES)],
        ]);
        $this->php($server);
        $this->installer->start($server, $data);
        Activity::event('server:web.install')->subject($server)->property(['app' => WebInstaller::APPS[$data['app']]['name']])->log();

        return new JsonResponse($this->payload($server));
    }

    public function uninstall(Request $request, Server $server): JsonResponse
    {
        $this->allow($request, $server, 'database.delete', 'file.delete');
        $this->php($server);
        $this->installer->uninstall($server);
        Activity::event('server:web.uninstall')->subject($server)->log();

        return new JsonResponse($this->payload($server));
    }

    private function website(Server $server): void
    {
        if (! WebHostingService::isWebsite($server)) {
            throw Fail::with('not_website');
        }
    }

    private function php(Server $server): void
    {
        if (! WebHostingService::isWebsite($server) || ! WebInstaller::isPhp($server)) {
            throw Fail::with('not_php');
        }
    }

    /** @return array<string, mixed> */
    private function payload(Server $server): array
    {
        $server->loadMissing('allocation.node', 'node');
        $agent = $server->node !== null ? $this->web->agentOf($server->node) : null;
        $full = WebDomain::query()->where('server_id', $server->id)->count() >= $this->web->maxDomains();
        $roomForSubdomain = Subdomain::query()->where('server_id', $server->id)->count() < $this->subdomains->limitFor($server);

        return [
            'php' => WebInstaller::isPhp($server),
            'agent' => $agent !== null && $agent['online'],
            'url' => $this->web->primaryUrl($server),
            'preview' => $this->web->previewUrl($server),
            'max' => $this->web->maxDomains(),
            'zones' => ! $full && $roomForSubdomain
                ? Zone::query()->where('available', true)->orderBy('domain')->get()->map(fn (Zone $zone): array => ['id' => $zone->id, 'domain' => $zone->domain])->values()
                : [],
            'domains' => $this->web->domainsOf($server)->map(fn (WebDomain $domain): array => [
                'id' => $domain->id,
                'hostname' => $domain->hostname,
                'own' => $domain->custom_domain_id !== null,
                'www' => $domain->www,
                'ready' => $domain->ready(),
                'ssl' => $domain->ssl_status,
                'ssl_error' => $domain->ssl_error,
                'url' => $domain->ready() ? $domain->url() : null,
                'records' => $this->web->records($domain),
            ])->values(),
            'apps' => collect(WebInstaller::APPS)->map(fn (array $app, string $id): array => ['id' => $id] + $app)->values(),
            'install' => WebInstaller::isPhp($server) ? $this->installer->status($server) : null,
        ];
    }
}
