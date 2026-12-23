<?php

declare(strict_types=1);

namespace ModernIndigo\Admin\Services;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Which version of the theme is installed, and which one is on GitHub.
 *
 * The installer writes storage/app/theme-version.json each time it runs: the version, the commit, the repository and
 * the branch it installed from. The latest version is the VERSION file of that branch on GitHub, kept for half an hour
 * so the overview does not call GitHub on every visit.
 */
class ThemeVersion
{
    public const string DEFAULT_REPO = 'MisterSuki/panel-Pterodactyl-Modern-Indigo';

    public const string DEFAULT_BRANCH = 'main';

    private const string CACHE_KEY = 'mi-admin:theme-latest';

    public function __construct(private readonly Cache $cache, private readonly ?string $markerPath = null) {}

    /** @return array{version: string|null, sha: string|null, at: string|null, repo: string, branch: string} */
    public function installed(): array
    {
        $data = null;
        $raw = @file_get_contents($this->markerPath ?? storage_path('app/theme-version.json'));
        if (is_string($raw)) {
            $data = json_decode($raw, true);
        }
        $data = is_array($data) ? $data : [];

        $version = is_string($data['version'] ?? null) && $this->looksLikeVersion($data['version']) ? $data['version'] : null;
        $sha = is_string($data['sha'] ?? null) && preg_match('/^[0-9a-f]{7,40}$/D', $data['sha']) === 1 ? $data['sha'] : null;
        $repo = is_string($data['repo'] ?? null) && preg_match('/^[A-Za-z0-9_.-]+\/[A-Za-z0-9_.-]+$/D', $data['repo']) === 1 ? $data['repo'] : self::DEFAULT_REPO;
        $branch = is_string($data['branch'] ?? null) && preg_match('/^[A-Za-z0-9_.\/-]{1,100}$/D', $data['branch']) === 1 && ! str_contains($data['branch'], '..')
            ? $data['branch'] : self::DEFAULT_BRANCH;

        return ['version' => $version, 'sha' => $sha, 'at' => is_string($data['at'] ?? null) ? $data['at'] : null, 'repo' => $repo, 'branch' => $branch];
    }

    /** @return array{version: string|null, sha: string|null, message: string|null} */
    public function latest(string $repo, string $branch): array
    {
        /** @var array{version: string|null, sha: string|null, message: string|null}|null $kept */
        $kept = $this->cache->get(self::CACHE_KEY.':'.$repo.':'.$branch);
        if (is_array($kept)) {
            return $kept;
        }

        $answer = ['version' => null, 'sha' => null, 'message' => null];
        try {
            $response = Http::withHeaders(['User-Agent' => 'pterodactyl-panel'])->connectTimeout(2)->timeout(4)
                ->get("https://raw.githubusercontent.com/{$repo}/{$branch}/VERSION");
            $version = mb_trim($response->body());
            if ($response->successful() && $this->looksLikeVersion($version)) {
                $answer['version'] = $version;
            }
            $commit = Http::withHeaders(['Accept' => 'application/vnd.github+json', 'User-Agent' => 'pterodactyl-panel'])
                ->connectTimeout(2)->timeout(4)
                ->get("https://api.github.com/repos/{$repo}/commits/{$branch}");
            $sha = (string) $commit->json('sha', '');
            if ($commit->successful() && preg_match('/^[0-9a-f]{40}$/D', $sha) === 1) {
                $answer['sha'] = $sha;
                $answer['message'] = mb_substr((string) strtok((string) $commit->json('commit.message', ''), "\n"), 0, 200);
            }
        } catch (Throwable) {
            // GitHub cannot be reached: asked again in five minutes.
        }

        $known = $answer['version'] !== null || $answer['sha'] !== null;
        $this->cache->put(self::CACHE_KEY.':'.$repo.':'.$branch, $answer, now()->addMinutes($known ? 30 : 5));

        return $answer;
    }

    public function forget(string $repo, string $branch): void
    {
        $this->cache->forget(self::CACHE_KEY.':'.$repo.':'.$branch);
    }

    /**
     * @return array{installed: string|null, latest: string|null, known: bool, upToDate: bool, message: string|null, repoUrl: string, command: string}
     */
    public function status(): array
    {
        $installed = $this->installed();
        $latest = $this->latest($installed['repo'], $installed['branch']);

        $upToDate = false;
        $known = false;
        if ($installed['version'] !== null && $latest['version'] !== null) {
            $known = true;
            $upToDate = version_compare($installed['version'], $latest['version'], '>=');
        } elseif ($installed['sha'] !== null && $latest['sha'] !== null) {
            $known = true;
            $upToDate = str_starts_with($latest['sha'], $installed['sha']);
        }

        return [
            'installed' => $installed['version'] ?? ($installed['sha'] !== null ? mb_substr($installed['sha'], 0, 7) : null),
            'latest' => $latest['version'] ?? ($latest['sha'] !== null ? mb_substr($latest['sha'], 0, 7) : null),
            'known' => $known,
            'upToDate' => $upToDate,
            'message' => $latest['message'],
            'repoUrl' => 'https://github.com/'.$installed['repo'],
            'command' => 'bash <(curl -fsSL https://raw.githubusercontent.com/'.$installed['repo'].'/'.$installed['branch'].'/install.sh) --update',
        ];
    }

    private function looksLikeVersion(string $value): bool
    {
        return preg_match('/^\d+\.\d+\.\d+$/D', $value) === 1;
    }
}
