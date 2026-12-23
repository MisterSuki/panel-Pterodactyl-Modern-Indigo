<?php

declare(strict_types=1);

namespace ModernIndigo\Web\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use ModernIndigo\Web\Services\WebHostingService;
use ModernIndigo\Web\Services\WebsiteService;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * The "Websites" page of the top bar, as on 1.x: the websites the person owns or was invited to, apart from the game
 * servers, each with the address it answers on.
 */
class SitesController
{
    public function __construct(private readonly WebsiteService $websites, private readonly WebHostingService $web) {}

    public function __invoke(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $eggs = $this->websites->kinds()->pluck('id')->all();
        if ($eggs === []) {
            return new JsonResponse(['data' => []]);
        }

        $servers = $user->accessibleServers()->with(['allocation', 'egg'])->whereIn('servers.egg_id', $eggs)
            ->orderBy('servers.name')->limit(100)->get();

        return new JsonResponse([
            'data' => $servers->map(fn (Server $server): array => [
                'uuid' => $server->uuid,
                'identifier' => $server->uuidShort,
                'name' => $server->name,
                'kind' => $server->egg->name ?? null,
                'suspended' => $server->isSuspended(),
                'owner' => $server->owner_id === $user->id,
                'url' => $this->web->primaryUrl($server),
                'preview' => $this->web->previewUrl($server),
            ])->values()->all(),
        ]);
    }
}
