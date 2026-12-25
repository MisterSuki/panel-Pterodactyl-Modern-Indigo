<?php

declare(strict_types=1);

namespace ModernIndigo\Install\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Pterodactyl\Contracts\Allocations\CreatesAllocations;
use Pterodactyl\Contracts\Nodes\CreatesNodes;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Models\Location;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\User;
use Throwable;

/**
 * A node made with a command: the panel gives a command with a token (valid one hour), run as root on the machine of
 * the node. The installer of the theme installs Docker and Wings, then sends the address, the memory and the disk of the
 * machine here: the node is created (with the ports of the servers), and the installer gets what "wings configure"
 * needs. The same command can be run again within the hour: it finds the node it made instead of making another.
 */
class NodeCommand
{
    public const int TTL = 3600;

    private const string PREFIX = 'mi-install:node-token:';

    public function __construct(
        private readonly CreatesNodes $nodes,
        private readonly CreatesAllocations $allocations,
        private readonly WingsInstaller $wings,
    ) {}

    /**
     * @param  array{name: string, location_id: ?int, fqdn: string, ports: string}  $plan
     * @return array{command: string, expires_at: string}
     */
    public function create(array $plan, User $admin, string $panelUrl): array
    {
        $token = Str::random(48);
        Cache::put(self::PREFIX.hash('sha256', $token), $plan + ['admin_id' => (int) $admin->id, 'node_id' => null], self::TTL);

        return [
            'command' => 'bash <(curl -fsSL https://raw.githubusercontent.com/'.WingsInstaller::themeRepo().'/install.sh) --wings --yes'
                .' --panel-url='.$panelUrl.' --node-token='.$token,
            'expires_at' => now()->addSeconds(self::TTL)->toIso8601String(),
        ];
    }

    /**
     * @return array{node_id: int, name: string, fqdn: string, scheme: string, token: string, email: string, warning: ?string}
     *
     * @throws DisplayException
     */
    public function register(string $token, string $address, int $memory, int $disk): array
    {
        $key = self::PREFIX.hash('sha256', $token);
        $plan = Cache::get($key);
        if (! is_array($plan) || ! is_int($plan['admin_id'] ?? null)) {
            throw new DisplayException('This command expired: make a new one in Admin > Nodes.');
        }
        $admin = User::query()->where('root_admin', true)->find($plan['admin_id']);
        if (! $admin instanceof User) {
            throw new DisplayException('The administrator who made this command is not an administrator any more.');
        }

        $fqdn = is_string($plan['fqdn'] ?? null) && $plan['fqdn'] !== '' ? Str::lower($plan['fqdn']) : $address;
        $isIp = filter_var($fqdn, FILTER_VALIDATE_IP) !== false;
        $https = str_starts_with((string) config('app.url'), 'https://');
        // Wings in https needs a certificate, which needs a domain name: an IP address stays in http.
        $scheme = $https && ! $isIp ? 'https' : 'http';
        $warning = $https && $isIp
            ? 'The panel is in https but this node has no domain name: browsers will refuse its console and its files (mixed content). Give it a domain (Admin > Nodes > the node > Settings), then run the command again.'
            : null;

        $node = is_int($plan['node_id'] ?? null) ? Node::query()->find($plan['node_id']) : null;
        try {
            if (! $node instanceof Node) {
                $node = $this->nodes->create([
                    'name' => (string) ($plan['name'] ?? 'Node'),
                    'location_id' => $this->location(is_int($plan['location_id'] ?? null) ? $plan['location_id'] : null),
                    'fqdn' => $fqdn,
                    'scheme' => $scheme,
                    'public' => true,
                    'behind_proxy' => false,
                    'maintenance_mode' => false,
                    'memory' => max(1, $memory),
                    'memory_overallocate' => 0,
                    'disk' => max(1, $disk),
                    'disk_overallocate' => 0,
                    'upload_size' => 100,
                    'daemon_listen' => 8080,
                    'daemon_sftp' => 2022,
                ]);
                Cache::put($key, ['node_id' => (int) $node->id] + $plan, self::TTL);
                $ports = trim((string) ($plan['ports'] ?? ''));
                if ($ports !== '') {
                    try {
                        $this->allocations->create($node, ['allocation_ip' => $address, 'allocation_ports' => array_map('trim', explode(',', $ports))]);
                    } catch (Throwable $exception) {
                        $warning = trim(($warning ?? '').' The ports '.$ports.' were not added ('.mb_substr($exception->getMessage(), 0, 150).'): add them in the Allocations tab of the node.');
                    }
                }
            }
        } catch (DisplayException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new DisplayException('The node could not be created: '.mb_substr($exception->getMessage(), 0, 200));
        }

        return [
            'node_id' => (int) $node->id,
            'name' => (string) $node->name,
            'fqdn' => (string) $node->fqdn,
            'scheme' => (string) $node->scheme,
            'token' => $this->wings->deployToken($admin),
            'email' => (string) $admin->email,
            'warning' => $warning,
        ];
    }

    /** The location chosen, else the first one, else a new "main". */
    private function location(?int $id): int
    {
        $location = ($id !== null ? Location::query()->find($id) : null) ?? Location::query()->orderBy('id')->first();
        if (! $location instanceof Location) {
            $location = Location::query()->forceCreate(['short' => 'main', 'long' => 'Main']);
        }

        return (int) $location->id;
    }
}
