<?php

declare(strict_types=1);

namespace ModernIndigo\Install\Services;

use Illuminate\Support\Facades\Crypt;
use phpseclib3\Net\SSH2;
use Pterodactyl\Contracts\Api\CreatesApiKeys;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Acl\Api\AdminAcl;

/**
 * Installs Wings on the machine of a node from the panel, as on 1.x: the panel connects with SSH and runs the installer
 * of the theme (--wings) with the address of the panel and a deployment key, so "wings configure" sets the node up.
 */
class WingsInstaller extends SshTask
{
    // Docker and Wings take a few minutes.
    protected const int LIMIT = 2400;

    public const string REPO = 'MisterSuki/panel-Pterodactyl-Modern-Indigo';

    private int $node = 0;

    public function __construct(PanelKey $key, private readonly CreatesApiKeys $keys)
    {
        parent::__construct($key);
    }

    public function forNode(Node|int $node): static
    {
        $copy = clone $this;
        $copy->node = $node instanceof Node ? (int) $node->id : $node;

        return $copy;
    }

    /** @throws DisplayException */
    public function start(User $admin, string $host, int $port, string $user, ?string $password, string $panelUrl): void
    {
        $this->launch([
            'host' => $host,
            'port' => $port,
            'user' => $user,
            'password' => $password,
            'token' => $this->deployToken($admin),
            // The address the admin opened the panel with (APP_URL can be wrong): Wings uses it to reach the panel.
            'panel_url' => rtrim($panelUrl, '/'),
        ]);
        $this->remember(['host' => $host]);
    }

    protected function slot(): string
    {
        return 'node-'.$this->node;
    }

    protected function command(): string
    {
        return 'mi-install:wings '.$this->node;
    }

    protected function secrets(array $request): array
    {
        return [(string) ($request['token'] ?? '')];
    }

    protected function connected(SSH2 $ssh, callable $log): void
    {
        $parts = explode(' ', trim((string) $ssh->getServerPublicHostKey()));
        $blob = base64_decode($parts[1] ?? '', true);
        $fingerprint = $blob !== false && $blob !== '' ? 'SHA256:'.rtrim(base64_encode(hash('sha256', $blob, true)), '=') : '?';
        $this->remember(['fingerprint' => $fingerprint]);
        $log('✓ Connected. Key of the machine: '.$fingerprint."\n\n");
    }

    protected function script(array $request): string
    {
        $installer = 'bash <(curl -fsSL '.$this->quote('https://raw.githubusercontent.com/'.self::themeRepo().'/install.sh').')';

        return 'export DEBIAN_FRONTEND=noninteractive; '
            .'command -v curl >/dev/null 2>&1 || { apt-get update -qq && apt-get install -y -qq curl; } ; '
            .$installer.' --wings --yes'
            .' --panel-url='.$this->quote((string) $request['panel_url'])
            .' --wings-token='.$this->quote((string) $request['token'])
            .' --node-id='.$this->node;
    }

    protected function finish(array $request, callable $log): ?string
    {
        $log("\n✓ Wings is installed and started.\n");

        return null;
    }

    protected function explainLog(string $end): ?string
    {
        $words = [
            'no such host' => 'dns', 'could not resolve host' => 'dns',
            'connection refused' => 'unreachable', 'i/o timeout' => 'unreachable', 'connection timed out' => 'unreachable',
            'x509' => 'certificate', 'certificate' => 'certificate',
            '401' => 'token', '403' => 'token', 'unauthorized' => 'token',
        ];
        foreach ($words as $word => $key) {
            if (str_contains($end, $word)) {
                return trans('ext-mi-install::messages.wings.'.$key);
            }
        }

        return parent::explainLog($end);
    }

    /** The repository and branch of the installed theme (from mi-admin when it is there), or the official one. */
    public static function themeRepo(): string
    {
        $class = 'ModernIndigo\\Admin\\Services\\ThemeVersion';
        if (class_exists($class)) {
            try {
                $installed = app($class)->installed();
                if (is_array($installed) && is_string($installed['repo'] ?? null) && is_string($installed['branch'] ?? null)
                    && preg_match('#^[\w.-]+/[\w.-]+$#', $installed['repo']) === 1 && preg_match('#^[\w./-]+$#', $installed['branch']) === 1) {
                    return $installed['repo'].'/'.$installed['branch'];
                }
            } catch (\Throwable) {
            }
        }

        return self::REPO.'/main';
    }

    /**
     * The application key with the right to the nodes that "wings configure" needs, made when there is none: the same
     * as the "Generate token" button of the node page of Pterodactyl 2.
     */
    private function deployToken(User $admin): string
    {
        $permissions = [];
        foreach (AdminAcl::getResourceList() as $resource) {
            $permissions[AdminAcl::COLUMN_IDENTIFIER.$resource] = $resource === AdminAcl::RESOURCE_NODES ? AdminAcl::READ | AdminAcl::WRITE : AdminAcl::NONE;
        }

        $key = ApiKey::query()->where('user_id', $admin->id)->where('key_type', ApiKey::TYPE_APPLICATION)->where($permissions)->first()
            ?? $this->keys->create(ApiKey::TYPE_APPLICATION, [
                'user_id' => $admin->id,
                'memo' => 'Automatically generated node deployment key.',
                'allowed_ips' => [],
            ], $permissions);

        return $key->identifier.Crypt::decrypt($key->token);
    }
}
