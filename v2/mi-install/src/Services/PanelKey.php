<?php

declare(strict_types=1);

namespace ModernIndigo\Install\Services;

use phpseclib3\Crypt\EC;
use phpseclib3\Crypt\PublicKeyLoader;

/**
 * The SSH key of the panel, made the first time: added once to a machine, it lets the panel in without password. It is
 * kept where the 1.x kept it (storage/app/wings-install), so a machine that already trusts it still does.
 */
class PanelKey
{
    public function __construct(private readonly ?string $directory = null) {}

    public function publicKey(): string
    {
        $private = $this->directory().'/id_ed25519';
        if (! is_file($private)) {
            $key = EC::createKey('Ed25519');
            file_put_contents($private, $key->toString('OpenSSH', ['comment' => $this->comment()]));
            @chmod($private, 0600);
            file_put_contents($private.'.pub', $key->getPublicKey()->toString('OpenSSH', ['comment' => $this->comment()]));
        }
        if (! is_file($private.'.pub')) {
            $key = PublicKeyLoader::loadPrivateKey((string) file_get_contents($private));
            file_put_contents($private.'.pub', $key->getPublicKey()->toString('OpenSSH', ['comment' => $this->comment()]));
        }

        return trim((string) file_get_contents($private.'.pub'));
    }

    public function privateKeyPath(): string
    {
        $this->publicKey();

        return $this->directory().'/id_ed25519';
    }

    public function directory(): string
    {
        $directory = $this->directory ?? storage_path('app/wings-install');
        if (! is_dir($directory)) {
            mkdir($directory, 0700, true);
        }

        return $directory;
    }

    private function comment(): string
    {
        return 'pterodactyl-panel@'.(parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'panel');
    }
}
