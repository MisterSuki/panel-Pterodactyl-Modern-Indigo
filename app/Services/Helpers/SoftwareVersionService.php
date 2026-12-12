<?php

namespace Pterodactyl\Services\Helpers;

use GuzzleHttp\Client;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Pterodactyl\Exceptions\Service\Helper\CdnVersionFetchingException;

class SoftwareVersionService
{
    public const VERSION_CACHE_KEY = 'pterodactyl:versioning_data';

    public const SERIES_CACHE_KEY = 'pterodactyl:latest_of_series';

    private const RELEASES_URL = 'https://api.github.com/repos/pterodactyl/panel/releases?per_page=100';

    private static array $result;

    /**
     * SoftwareVersionService constructor.
     */
    public function __construct(
        protected CacheRepository $cache,
        protected Client $client,
    ) {
        self::$result = $this->cacheVersionData();
    }

    /**
     * Get the latest version this panel can be updated to: the newest one of its own major version. The CDN only knows
     * the newest of all, and a 1.x panel cannot be updated to 2.x (it is another program, installed next to the old one).
     */
    public function getPanel(): string
    {
        $latest = Arr::get(self::$result, 'panel') ?? 'error';

        return $this->getNextMajor() === null ? $latest : $this->latestOfSeries();
    }

    /**
     * Get the latest version of the panel when it belongs to a newer major version than this one, or null.
     */
    public function getNextMajor(): ?string
    {
        $latest = Arr::get(self::$result, 'panel');
        $current = (string) config('app.version');
        if (!is_string($latest) || !$this->isRelease($latest) || !$this->isRelease($current)) {
            return null;
        }

        return (int) $latest > (int) $current ? $latest : null;
    }

    /**
     * Get the newest stable release on GitHub with the same major version as this panel. When GitHub does not answer,
     * the version of this panel is returned: never one that would break it.
     */
    public function latestOfSeries(): string
    {
        $current = (string) config('app.version');
        if (!$this->isRelease($current)) {
            return $current;
        }

        $kept = $this->cache->get(self::SERIES_CACHE_KEY);
        if (!is_array($kept) || !array_key_exists('version', $kept)) {
            $kept = ['version' => $this->fetchLatestOfSeries((int) $current)];
            // A failed look is kept for a short time, so that the pages do not wait for GitHub again and again.
            $minutes = $kept['version'] === null ? 5 : (int) config('pterodactyl.cdn.cache_time', 60);
            $this->cache->put(self::SERIES_CACHE_KEY, $kept, CarbonImmutable::now()->addMinutes($minutes));
        }

        $latest = $kept['version'];

        return is_string($latest) && version_compare($latest, $current) > 0 ? $latest : $current;
    }

    /**
     * Forget the kept answers and ask again.
     */
    public function refresh(): void
    {
        $this->cache->forget(self::VERSION_CACHE_KEY);
        $this->cache->forget(self::SERIES_CACHE_KEY);
        self::$result = $this->cacheVersionData();
    }

    private function isRelease(string $version): bool
    {
        return preg_match('/^\d+\.\d+\.\d+$/', $version) === 1;
    }

    private function fetchLatestOfSeries(int $major): ?string
    {
        try {
            $response = $this->client->request('GET', self::RELEASES_URL, [
                'connect_timeout' => 2,
                'timeout' => 4,
                'headers' => ['Accept' => 'application/vnd.github+json', 'User-Agent' => 'pterodactyl-panel'],
            ]);
            $newest = null;
            foreach ((array) json_decode((string) $response->getBody(), true) as $release) {
                $version = ltrim((string) Arr::get((array) $release, 'tag_name', ''), 'v');
                if (!$this->isRelease($version) || (int) $version !== $major || Arr::get((array) $release, 'prerelease') || Arr::get((array) $release, 'draft')) {
                    continue;
                }
                if ($newest === null || version_compare($version, $newest) > 0) {
                    $newest = $version;
                }
            }

            return $newest;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Get the latest version of the daemon from the CDN servers.
     */
    public function getDaemon(): string
    {
        return Arr::get(self::$result, 'wings') ?? 'error';
    }

    /**
     * Get the URL to the discord server.
     */
    public function getDiscord(): string
    {
        return Arr::get(self::$result, 'discord') ?? 'https://pterodactyl.io/discord';
    }

    /**
     * Get the URL for donations.
     */
    public function getDonations(): string
    {
        return Arr::get(self::$result, 'donations') ?? 'https://github.com/sponsors/matthewpi';
    }

    /**
     * Determine if the current version of the panel is the latest.
     */
    public function isLatestPanel(): bool
    {
        if (config('app.version') === 'canary') {
            return true;
        }

        return version_compare(config('app.version'), $this->getPanel()) >= 0;
    }

    /**
     * Determine if a passed daemon version string is the latest.
     */
    public function isLatestDaemon(string $version): bool
    {
        if ($version === 'develop') {
            return true;
        }

        return version_compare($version, $this->getDaemon()) >= 0;
    }

    /**
     * Keeps the versioning cache up-to-date with the latest results from the CDN.
     */
    protected function cacheVersionData(): array
    {
        return $this->cache->remember(self::VERSION_CACHE_KEY, CarbonImmutable::now()->addMinutes(config('pterodactyl.cdn.cache_time', 60)), function () {
            try {
                $response = $this->client->request('GET', config('pterodactyl.cdn.url'));

                if ($response->getStatusCode() === 200) {
                    return json_decode($response->getBody(), true);
                }

                throw new CdnVersionFetchingException();
            } catch (\Exception) {
                return [];
            }
        });
    }
}
