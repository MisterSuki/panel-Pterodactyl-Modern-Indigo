<?php

declare(strict_types=1);

namespace ModernIndigo\Web\Services;

use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use ModernIndigo\Web\Models\WebDomain;
use Pterodactyl\Contracts\Databases\DeletesDatabases;
use Pterodactyl\Contracts\Databases\DeploysServerDatabases;
use Pterodactyl\Contracts\Files\ListsDirectories;
use Pterodactyl\Contracts\Files\ReadsFileContents;
use Pterodactyl\Contracts\Files\WritesFileContents;
use Pterodactyl\Contracts\Servers\ReadsServerState;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Models\Database;
use Pterodactyl\Models\Server;
use Throwable;

/**
 * Installs a CMS on a PHP site in one click. The panel only writes a job file in the site; the image of the PHP sites
 * (modern-indigo/web) sees it, does the installation inside the container, and writes how it goes in a status file the
 * page reads.
 */
class WebInstaller
{
    private const string JOB = '.web/install.json';

    private const string STATUS = '.web/install.status';

    /** A job that says "running" for longer than this was interrupted. */
    private const int STALE_SECONDS = 900;

    /** The address of the machine as the containers see it, for a database server that listens on the machine. */
    private const string DOCKER_GATEWAY = '172.18.0.1';

    public const array APPS = [
        'wordpress' => ['name' => 'WordPress', 'account' => true],
        'joomla' => ['name' => 'Joomla', 'account' => true],
        'prestashop' => ['name' => 'PrestaShop', 'account' => true],
        'nextcloud' => ['name' => 'Nextcloud', 'account' => true],
        'dolibarr' => ['name' => 'Dolibarr', 'account' => true],
        'clientxcms' => ['name' => 'ClientXCMS', 'account' => false],
        'whmcs' => ['name' => 'WHMCS', 'account' => false],
        'drupal' => ['name' => 'Drupal', 'account' => false],
    ];

    public const array LOCALES = ['en_US', 'fr_FR', 'de_DE', 'es_ES', 'it_IT', 'pt_PT', 'nl_NL'];

    public function __construct(
        private readonly WebHostingService $web,
        private readonly Encrypter $encrypter,
    ) {}

    public static function isPhp(Server $server): bool
    {
        return str_starts_with((string) $server->image, 'modern-indigo/web:');
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws DisplayException
     */
    public function start(Server $server, array $data): void
    {
        $this->ready($server);
        $url = $this->siteUrl($server);
        if ($data['app'] === 'whmcs') {
            $this->requireWhmcsFile($server);
        }
        $database = $this->database($server);

        $this->writeStatus($server, (string) $data['app']);
        app(WritesFileContents::class)->write($server, self::JOB, (string) json_encode([
            'app' => $data['app'],
            'url' => $url,
            'domain' => (string) parse_url($url, PHP_URL_HOST),
            'title' => $data['title'] ?? $server->name,
            'admin_user' => $data['admin_user'] ?? '',
            'admin_password' => $data['admin_password'] ?? '',
            'admin_email' => $data['admin_email'] ?? '',
            'locale' => $data['locale'],
            'db' => $database,
        ]));
    }

    /**
     * Empties the site and drops the database the installer made.
     *
     * @throws DisplayException
     */
    public function uninstall(Server $server): void
    {
        $this->ready($server);
        $this->dropDatabases($server);
        $this->writeStatus($server, 'uninstall');
        app(WritesFileContents::class)->write($server, self::JOB, (string) json_encode(['app' => 'uninstall', 'url' => $this->web->primaryUrl($server) ?? '']));
    }

    /**
     * How the last installation goes, as the site wrote it.
     *
     * @return array{state: string, app: string, step: string, url: string|null, admin_url: string|null}|null
     */
    public function status(Server $server): ?array
    {
        try {
            $status = json_decode(app(ReadsFileContents::class)->read($server, self::STATUS, 4096), true);
        } catch (Throwable) {
            return null;
        }
        if (! is_array($status) || (! isset(self::APPS[$status['app'] ?? '']) && ($status['app'] ?? '') !== 'uninstall')) {
            return null;
        }
        if (($status['state'] ?? '') === 'running' && time() - (int) ($status['at'] ?? 0) > self::STALE_SECONDS) {
            $status['state'] = 'failed';
            $status['step'] = Fail::text('install_interrupted');
        }

        return [
            'state' => (string) ($status['state'] ?? ''),
            'app' => (string) $status['app'],
            'step' => mb_substr((string) ($status['step'] ?? ''), 0, 300),
            'url' => $this->link($status['url'] ?? ''),
            'admin_url' => $this->link($status['admin_url'] ?? ''),
        ];
    }

    private function writeStatus(Server $server, string $app): void
    {
        app(WritesFileContents::class)->write($server, self::STATUS, (string) json_encode([
            'state' => 'running', 'app' => $app, 'step' => 'Waiting for the site', 'url' => '', 'admin_url' => '', 'at' => time(),
        ]));
    }

    /** @throws DisplayException */
    private function ready(Server $server): void
    {
        try {
            $state = app(ReadsServerState::class)->read($server)->state;
        } catch (Throwable) {
            $state = 'offline';
        }
        if ($state !== 'running') {
            throw Fail::with('install_start_site');
        }
        if (($this->status($server)['state'] ?? null) === 'running') {
            throw Fail::with('install_running');
        }
    }

    /** @throws DisplayException */
    private function requireWhmcsFile(Server $server): void
    {
        foreach (app(ListsDirectories::class)->list($server, '/') as $file) {
            if (preg_match('/^whmcs.*\.zip$/i', (string) ($file['name'] ?? '')) === 1) {
                return;
            }
        }

        throw Fail::with('install_whmcs_zip');
    }

    /**
     * The address the CMS is set up for: its domain in HTTPS once the certificate is there.
     *
     * @throws DisplayException
     */
    private function siteUrl(Server $server): string
    {
        $domains = $this->web->domainsOf($server)->filter(fn (WebDomain $domain): bool => $domain->ready());
        if ($domains->isEmpty()) {
            throw Fail::with('install_domain');
        }
        $domain = $domains->firstWhere('ssl_status', WebDomain::SSL_ACTIVE);
        if ($domain === null && $domains->contains('ssl_status', WebDomain::SSL_PENDING)) {
            throw Fail::with('install_https');
        }

        return ($domain ?? $domains->first())->url();
    }

    private function link(mixed $url): ?string
    {
        return is_string($url) && preg_match('#^https?://#i', $url) === 1 ? mb_substr($url, 0, 500) : null;
    }

    /**
     * A new database for the CMS, the one of an earlier installation being dropped first.
     *
     * @return array{host: string, port: int, name: string, user: string, password: string}
     *
     * @throws DisplayException
     */
    private function database(Server $server): array
    {
        $this->dropDatabases($server);

        $database = DB::transaction(function () use ($server): Database {
            if ($server->databases()->lockForUpdate()->count() >= (int) $server->database_limit) {
                throw Fail::with('install_database_room');
            }

            return app(DeploysServerDatabases::class)->deploy($server, ['database' => 'site'.mb_substr(bin2hex(random_bytes(3)), 0, 5), 'remote' => '%']);
        });

        $host = (string) $database->host->host;

        return [
            'host' => in_array($host, ['127.0.0.1', 'localhost', '::1'], true) ? self::DOCKER_GATEWAY : $host,
            'port' => (int) $database->host->port,
            'name' => $database->database,
            'user' => $database->username,
            'password' => (string) $this->encrypter->decrypt($database->password),
        ];
    }

    /** Only the databases the installer made (s<id>_site<hex>) are dropped, never one the person made. */
    private function dropDatabases(Server $server): void
    {
        foreach ($server->databases()->get() as $old) {
            if (preg_match('/^s\d+_site[0-9a-f]{5}$/', (string) $old->database) === 1) {
                app(DeletesDatabases::class)->delete($old);
            }
        }
    }
}
