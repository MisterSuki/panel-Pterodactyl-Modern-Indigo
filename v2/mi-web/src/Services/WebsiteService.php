<?php

declare(strict_types=1);

namespace ModernIndigo\Web\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Pterodactyl\Contracts\Eggs\ImportsEggs;
use Pterodactyl\Contracts\Eggs\UpdatesEggsFromImports;
use Pterodactyl\Contracts\Servers\ChangesServerEgg;
use Pterodactyl\Contracts\Servers\CreatesServers;
use Pterodactyl\Contracts\Servers\ReinstallsServers;
use Pterodactyl\Contracts\Servers\UpdatesServerDockerImage;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * The websites themselves: their eggs (PHP, Node.js, Python, Emby), making a site for someone, and changing the kind or
 * the version of a site.
 */
class WebsiteService
{
    public const string AUTHOR = 'mistersuki@proton.me';

    public function __construct(private readonly WebHostingService $web) {}

    /**
     * The eggs of the websites, PHP first.
     *
     * @return Collection<int, Egg>
     */
    public function kinds(): Collection
    {
        return Egg::query()->with('variables')->get()
            ->filter(fn (Egg $egg): bool => in_array(WebHostingService::FEATURE, (array) $egg->inherit_features, true))
            ->sortBy(fn (Egg $egg): int => ['php' => 0, 'nodejs' => 1, 'python' => 2, 'emby' => 3][$this->key($egg)] ?? 4)
            ->values()->toBase();
    }

    /**
     * Imports the eggs of the websites, or brings them up to date. It can run any number of times.
     *
     * @return list<string> the names of the eggs
     */
    public function installEggs(): array
    {
        $names = [];
        foreach (glob(dirname(__DIR__, 2).'/resources/eggs/*.json') ?: [] as $path) {
            $decoded = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
            $file = new UploadedFile($path, basename($path), 'application/json', null, true);
            $egg = Egg::query()->where('author', $decoded['author'])->where('name', $decoded['name'])->first();
            $egg instanceof Egg ? app(UpdatesEggsFromImports::class)->update($egg, $file) : app(ImportsEggs::class)->import($file);
            $names[] = (string) $decoded['name'];
        }

        return $names;
    }

    public function eggsInstalled(): bool
    {
        return $this->kinds()->isNotEmpty();
    }

    /** @return array<string, mixed> */
    public function present(Server $server): array
    {
        return [
            'current' => $server->egg_id,
            'image' => $server->image,
            'kinds' => $this->kinds()->map(fn (Egg $egg): array => [
                'id' => $egg->id,
                'name' => $egg->name,
                'key' => $this->key($egg),
                'versions' => collect($egg->docker_images ?? [])->map(fn ($image, $label): array => ['label' => (string) $label, 'image' => (string) $image])->values()->all(),
            ])->all(),
        ];
    }

    /**
     * A new website for someone. It starts as PHP: the person chooses its kind in its "Website" page.
     *
     * @throws DisplayException
     */
    public function create(User $owner, string $name, int $memory, int $disk, int $cpu, ?int $nodeId = null): Server
    {
        $egg = $this->kinds()->first();
        if (! $egg instanceof Egg) {
            throw Fail::with('no_web_eggs');
        }
        $allocation = $this->freeAllocation($nodeId);
        if (! $allocation instanceof Allocation) {
            throw Fail::with($nodeId !== null ? 'no_port_node' : 'no_port');
        }

        $environment = [];
        foreach ($egg->variables as $variable) {
            $environment[$variable->env_variable] = (string) $variable->default_value;
        }

        return app(CreatesServers::class)->create([
            'name' => Str::limit(mb_trim($name) ?: 'Site', 60, ''),
            'description' => 'Website',
            'owner_id' => $owner->id,
            'egg_id' => $egg->id,
            'node_id' => $allocation->node_id,
            'allocation_id' => $allocation->id,
            'memory' => $memory,
            'swap' => 0,
            'disk' => $disk,
            'io' => 500,
            'cpu' => $cpu,
            'threads' => null,
            'oom_disabled' => true,
            'database_limit' => 1,
            'allocation_limit' => 0,
            'backup_limit' => 2,
            'startup' => $egg->startup,
            'image' => (string) Arr::first($egg->docker_images ?? []),
            'environment' => $environment,
            'skip_scripts' => false,
            'start_on_completion' => true,
        ]);
    }

    /**
     * Another kind of site (PHP, Node.js…) or another version of the same kind. A new kind is installed again: the files
     * of the site are kept, its program is put in place.
     *
     * @throws DisplayException
     */
    public function switchKind(Server $server, int $eggId, ?string $image): Server
    {
        if (! WebHostingService::isWebsite($server)) {
            throw Fail::with('not_website');
        }
        $egg = $this->kinds()->firstWhere('id', $eggId);
        if (! $egg instanceof Egg) {
            throw Fail::with('unknown_kind');
        }
        $images = array_values(array_map('strval', (array) ($egg->docker_images ?? [])));
        if ($image !== null && ! in_array($image, $images, true)) {
            throw Fail::with('unknown_version');
        }

        if ($server->egg_id !== $egg->id) {
            $server = app(ChangesServerEgg::class)->change($server, $egg, true);
            if ($image !== null && $image !== $server->image) {
                $server = app(UpdatesServerDockerImage::class)->update($server, $image);
            }
            if ($server->isInstalled()) {
                $server = app(ReinstallsServers::class)->reinstall($server);
            }
        } elseif ($image !== null && $image !== $server->image) {
            $server = app(UpdatesServerDockerImage::class)->update($server, $image);
        }

        return $server->fresh() ?? $server;
    }

    /** A free port, on the nodes whose web agent answers first. */
    private function freeAllocation(?int $nodeId): ?Allocation
    {
        $nodes = $nodeId !== null ? Node::query()->whereKey($nodeId)->get() : Node::query()->orderBy('id')->get();
        $nodes = $nodes->sortBy(fn (Node $node): int => ($this->web->agentOf($node)['online'] ?? false) ? 0 : 1);
        foreach ($nodes as $node) {
            $allocation = Allocation::query()->where('node_id', $node->id)->whereNull('server_id')->orderBy('port')->first();
            if ($allocation instanceof Allocation) {
                return $allocation;
            }
        }

        return null;
    }

    public function key(Egg $egg): string
    {
        $name = mb_strtolower($egg->name);

        return match (true) {
            str_contains($name, 'emby') => 'emby',
            str_contains($name, 'node') => 'nodejs',
            str_contains($name, 'python') => 'python',
            str_contains($name, 'php') => 'php',
            default => 'other',
        };
    }
}
