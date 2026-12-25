<?php

declare(strict_types=1);

namespace ModernIndigo\Install\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Models\DatabaseHost;

/**
 * A database host made with a command: the panel gives a command with a token (valid one hour), run as root on the
 * machine of the databases; the installer of the theme installs MariaDB there, creates the user, then sends the
 * address and the password back here, and the host is saved once the panel can connect to it.
 */
class DatabaseHostCommand
{
    public const int TTL = 3600;

    private const string PREFIX = 'mi-install:database-token:';

    public function __construct(private readonly DatabaseHostInstaller $installer) {}

    /**
     * @param  array{name: string, node_id: ?int, db_host: string, db_user: string}  $plan
     * @return array{command: string, expires_at: string}
     */
    public function create(array $plan, string $panelUrl): array
    {
        $token = Str::random(48);
        Cache::put(self::PREFIX.hash('sha256', $token), $plan, self::TTL);

        return [
            'command' => 'bash <(curl -fsSL https://raw.githubusercontent.com/'.WingsInstaller::themeRepo().'/install.sh) --database-host'
                .' --panel-url='.$panelUrl.' --db-token='.$token.' --db-user='.$plan['db_user'],
            'expires_at' => now()->addSeconds(self::TTL)->toIso8601String(),
        ];
    }

    /**
     * Saves the host the command made. The token is kept until it works, so a host the panel could not reach yet (a
     * firewall) can be sent again with the same command.
     *
     * @throws DisplayException
     */
    public function register(string $token, string $address, string $password): DatabaseHost
    {
        $key = self::PREFIX.hash('sha256', $token);
        $plan = Cache::get($key);
        if (! is_array($plan) || ! is_string($plan['db_user'] ?? null)) {
            throw new DisplayException('This command expired or was already used: make a new one in Admin > Database Hosts.');
        }

        $host = is_string($plan['db_host'] ?? null) && $plan['db_host'] !== '' ? $plan['db_host'] : $address;
        try {
            $saved = $this->installer->save([
                'name' => (string) ($plan['name'] ?? 'MariaDB'),
                'node_id' => is_int($plan['node_id'] ?? null) ? $plan['node_id'] : null,
                'db_host' => $host,
                'db_user' => $plan['db_user'],
            ], $password);
        } catch (DisplayException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            throw new DisplayException(trans('ext-mi-install::messages.database.unreachable', ['host' => $host, 'error' => mb_substr($exception->getMessage(), 0, 200)]));
        }
        Cache::forget($key);

        return $saved;
    }
}
