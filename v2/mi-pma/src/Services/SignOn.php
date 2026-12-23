<?php

declare(strict_types=1);

namespace ModernIndigo\Pma\Services;

use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Pterodactyl\Models\Database;

/**
 * The one-minute, single-use links that open a database in phpMyAdmin already signed in, as on 1.x. The link only
 * holds a random token: phpMyAdmin's sign-in script trades it with the panel for the credentials, proving who it is
 * with the shared secret. The credentials never appear in a link.
 */
class SignOn
{
    public const string TOKEN_PATTERN = '/^[A-Za-z0-9]{64}$/';

    private const string CACHE_PREFIX = 'phpmyadmin-signon:';

    private const int TTL_SECONDS = 60;

    public function __construct(private readonly CacheRepository $cache, private readonly PmaConfig $config) {}

    public function issue(Database $database): string
    {
        $token = Str::random(64);
        // Only a hash of the token is stored, so reading the cache does not give anyone a usable link.
        $this->cache->put(self::CACHE_PREFIX.hash('sha256', $token), ['database_id' => $database->id], self::TTL_SECONDS);

        return $this->config->url().'/signon.php?token='.$token;
    }

    /**
     * Trades a token for the credentials. A token works once: it is removed as it is read.
     *
     * @return array{user: string, password: string, host: string, port: int, database: string}|null
     */
    public function redeem(string $token): ?array
    {
        if (preg_match(self::TOKEN_PATTERN, $token) !== 1) {
            return null;
        }
        $entry = $this->cache->pull(self::CACHE_PREFIX.hash('sha256', $token));
        if (! is_array($entry) || ! isset($entry['database_id'])) {
            return null;
        }
        $database = Database::query()->with('host')->find((int) $entry['database_id']);

        return $database instanceof Database ? $this->credentialsFor($database) : null;
    }

    /** @return array{user: string, password: string, host: string, port: int, database: string} */
    public function credentialsFor(Database $database): array
    {
        $host = $database->host;

        return [
            'user' => (string) $database->username,
            'password' => (string) Crypt::decrypt($database->password),
            'host' => (string) $host->host,
            'port' => (int) $host->port,
            'database' => (string) $database->database,
        ];
    }
}
