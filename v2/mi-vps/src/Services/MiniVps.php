<?php

declare(strict_types=1);

namespace ModernIndigo\Vps\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Pterodactyl\Contracts\Eggs\ImportsEggs;
use Pterodactyl\Contracts\Eggs\UpdatesEggsFromImports;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * The Mini VPS: a small isolated Linux (Debian, Ubuntu, Alpine, Arch) in a server, root in it, its commands in the
 * Console. Its egg has the feature "mini_vps": its servers are listed with the VPS.
 */
class MiniVps
{
    public const string FEATURE = 'mini_vps';

    /** @return list<string> the names of the eggs, imported or brought up to date */
    public function install(): array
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

    /** @return Collection<int, Egg> */
    public function eggs(): Collection
    {
        return Egg::query()->get()->filter(fn (Egg $egg): bool => in_array(self::FEATURE, (array) $egg->inherit_features, true))->values()->toBase();
    }

    /**
     * The Mini VPS a person can open (their own and those they are a sub-user of).
     *
     * @return list<array{uuid: string, identifier: string, name: string, suspended: bool}>
     */
    public function of(User $user): array
    {
        $eggs = $this->eggs()->pluck('id')->all();
        if ($eggs === []) {
            return [];
        }

        return $user->accessibleServers()->whereIn('servers.egg_id', $eggs)->orderBy('servers.name')->limit(100)->get()
            ->map(fn (Server $server): array => [
                'uuid' => $server->uuid,
                'identifier' => $server->uuidShort,
                'name' => $server->name,
                'suspended' => $server->isSuspended(),
            ])->values()->all();
    }
}
