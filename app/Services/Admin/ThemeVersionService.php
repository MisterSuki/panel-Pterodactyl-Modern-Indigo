<?php

namespace Pterodactyl\Services\Admin;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Contracts\Cache\Repository as CacheRepository;

/**
 * Tells the admin overview whether the installed theme (this repository) is behind the one on GitHub, so a push there
 * shows up here as "an update is available". The version is the commit the files were installed from: the installer
 * writes it to storage/app/theme-version.json, and this compares it with the latest commit on GitHub.
 */
class ThemeVersionService
{
    public const CACHE_KEY = 'theme:latest-commit';

    public const VERSION_CACHE_KEY = 'theme:latest-version';

    private const MARKER = 'theme-version.json';

    public function __construct(private CacheRepository $cache)
    {
    }

    /**
     * Forgets the kept answers, so the next look asks GitHub again. Used by the "check now" link.
     */
    public function refresh(): void
    {
        $this->cache->forget(self::CACHE_KEY);
        $this->cache->forget(self::VERSION_CACHE_KEY);
    }

    /**
     * The installed version of the theme, from the VERSION file at the panel root (what the installer ships and updates),
     * with the config value as a fallback. Null when neither looks like a version.
     */
    public function version(): ?string
    {
        try {
            $path = base_path('VERSION');
            if (is_file($path)) {
                $value = trim((string) file_get_contents($path));
                if ($this->looksLikeVersion($value)) {
                    return ltrim($value, 'vV');
                }
            }
        } catch (\Throwable) {
            // fall through to the config fallback
        }

        $config = (string) config('pterodactyl.theme.version', '');

        return $this->looksLikeVersion($config) ? ltrim($config, 'vV') : null;
    }

    /**
     * The version in the VERSION file on GitHub, kept for a while. Lets the overview show the version an update brings.
     */
    public function latestVersion(): ?string
    {
        return $this->rememberAnswer(self::VERSION_CACHE_KEY, function () {
            try {
                $response = Http::withHeaders(['User-Agent' => 'pterodactyl-panel'])
                    ->connectTimeout(2)
                    ->timeout(3)
                    ->get('https://raw.githubusercontent.com/' . $this->repo() . '/' . $this->branch() . '/VERSION');

                if (!$response->successful()) {
                    return null;
                }
                $value = trim($response->body());

                return $this->looksLikeVersion($value) ? ltrim($value, 'vV') : null;
            } catch (\Throwable) {
                return null;
            }
        });
    }

    /**
     * Keeps the answer of GitHub for a while, the failed ones too: without that, a GitHub that does not answer (or the
     * free limit of its API reached) made every visit of the overview wait for it again.
     */
    private function rememberAnswer(string $key, \Closure $fetch): mixed
    {
        $kept = $this->cache->get($key);
        if (is_array($kept) && array_key_exists('answer', $kept)) {
            return $kept['answer'];
        }

        $answer = $fetch();
        $minutes = $answer === null ? 5 : max(1, (int) config('pterodactyl.theme.cache_time', 30));
        $this->cache->put($key, ['answer' => $answer], CarbonImmutable::now()->addMinutes($minutes));

        return $answer;
    }

    private function looksLikeVersion(string $value): bool
    {
        return preg_match('/^v?\d+(\.\d+){0,3}(-[0-9A-Za-z.]+)?$/', $value) === 1;
    }

    public function name(): string
    {
        return (string) config('pterodactyl.theme.name');
    }

    public function author(): string
    {
        // The name set in the config, or, if none, the owner of the GitHub repository.
        return (string) (config('pterodactyl.theme.author') ?: strtok($this->repo(), '/'));
    }

    public function repo(): string
    {
        return (string) config('pterodactyl.theme.repo');
    }

    public function branch(): string
    {
        return (string) config('pterodactyl.theme.branch');
    }

    public function repoUrl(): string
    {
        return 'https://github.com/' . $this->repo();
    }

    /**
     * The command that updates the panel from this repository.
     */
    public function updateCommand(): string
    {
        return 'bash <(curl -s https://raw.githubusercontent.com/' . $this->repo() . '/' . $this->branch() . '/install.sh) --update';
    }

    /**
     * The command that moves the panel to Pterodactyl 2.0 with the theme.
     */
    public function moveToV2Command(): string
    {
        return 'bash <(curl -s https://raw.githubusercontent.com/' . $this->repo() . '/' . $this->branch() . '/install.sh) --to-v2';
    }

    /**
     * What was installed: when the theme was installed, and the commit it came from when it is known. Null when the panel
     * was themed before this was added (no marker at all).
     *
     * @return array{sha: string|null, at: string|null}|null
     */
    public function installed(): ?array
    {
        try {
            $path = storage_path('app/' . self::MARKER);
            if (!is_file($path)) {
                return null;
            }
            $data = json_decode((string) file_get_contents($path), true);
            if (!is_array($data)) {
                return null;
            }
            $sha = (string) ($data['sha'] ?? '');
            $sha = preg_match('/^[0-9a-f]{7,40}$/', $sha) ? $sha : null;
            $at = isset($data['at']) ? (string) $data['at'] : null;
            if ($sha === null && $at === null) {
                return null;
            }

            return ['sha' => $sha, 'at' => $at];
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * The latest commit on GitHub: its id, when it was made and its message. Kept for a while so the page does not call
     * GitHub on every visit (and stays within the API's free limit).
     *
     * @return array{sha: string, at: string|null, message: string}|null
     */
    public function latest(): ?array
    {
        return $this->rememberAnswer(self::CACHE_KEY, function () {
            try {
                $response = Http::withHeaders(['Accept' => 'application/vnd.github+json', 'User-Agent' => 'pterodactyl-panel'])
                    ->connectTimeout(2)
                    ->timeout(3)
                    ->get('https://api.github.com/repos/' . $this->repo() . '/commits/' . $this->branch());

                if (!$response->successful()) {
                    return null;
                }
                $sha = (string) $response->json('sha', '');
                if (!preg_match('/^[0-9a-f]{40}$/', $sha)) {
                    return null;
                }

                return [
                    'sha' => $sha,
                    'at' => $response->json('commit.author.date'),
                    'message' => (string) $response->json('commit.message', ''),
                ];
            } catch (\Throwable) {
                return null;
            }
        });
    }

    /**
     * What the overview shows: whether the check worked, whether it is up to date, and the little bits of text it needs.
     *
     * @return array{known: bool, upToDate: bool, installed: ?string, latest: ?string, latestAt: ?string, message: ?string, repoUrl: string, branch: string}
     */
    public function status(): array
    {
        $installed = $this->installed();
        $latest = $this->latest();
        $known = $installed !== null && $latest !== null;

        // Up to date when the same commit is installed, or when the theme was installed after the latest commit was made
        // (the reliable signal: it does not depend on the commit id having been read at install time). A minute of slack
        // absorbs a small clock difference between the server and GitHub.
        $upToDate = false;
        if ($known) {
            if (!empty($installed['sha']) && !empty($latest['sha']) && str_starts_with($latest['sha'], $installed['sha'])) {
                $upToDate = true;
            } elseif (!empty($installed['at']) && !empty($latest['at'])) {
                $installedAt = strtotime($installed['at']);
                $latestAt = strtotime($latest['at']);
                $upToDate = $installedAt !== false && $latestAt !== false && $installedAt + 60 >= $latestAt;
            }
        }

        return [
            'name' => $this->name(),
            'author' => $this->author(),
            'version' => $this->version(),
            'latestVersion' => $this->latestVersion(),
            'known' => $known,
            'upToDate' => $upToDate,
            'installed' => $installed['sha'] ?? null,
            'latest' => $latest['sha'] ?? null,
            'latestAt' => $latest['at'] ?? null,
            'message' => $latest !== null ? strtok((string) $latest['message'], "\n") : null,
            'repoUrl' => $this->repoUrl(),
            'branch' => $this->branch(),
            'command' => $this->updateCommand(),
            'v2Command' => $this->moveToV2Command(),
        ];
    }
}
