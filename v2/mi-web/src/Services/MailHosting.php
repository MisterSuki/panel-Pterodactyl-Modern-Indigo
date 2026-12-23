<?php

declare(strict_types=1);

namespace ModernIndigo\Web\Services;

use ModernIndigo\Web\Models\MailBox;
use ModernIndigo\Web\Models\MailDomain;
use ModernIndigo\Web\Models\WebDomain;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Models\Server;

/**
 * The email of the websites. The mail server runs apart (its agent installs Postfix, Dovecot and a webmail); the panel
 * says which domains and mailboxes it serves, and checks the DNS records each domain needs.
 */
class MailHosting
{
    public const int DEFAULT_BOXES = 5;

    public const int DEFAULT_QUOTA = 1024;

    private const int OFFLINE_AFTER = 300;

    public function __construct(private readonly WebSettings $settings, private readonly Resolver $resolver) {}

    public function hostname(): string
    {
        return (string) $this->settings->get('mail_hostname', '');
    }

    public function webmail(): string
    {
        return (string) $this->settings->get('mail_webmail', '');
    }

    public function maxBoxes(): int
    {
        return $this->settings->int('mail_max_boxes', self::DEFAULT_BOXES, 1, 100);
    }

    public function quotaMb(): int
    {
        return $this->settings->int('mail_quota_mb', self::DEFAULT_QUOTA, 50, 102400);
    }

    /** @param array{hostname: string, webmail: string, max_boxes: int, quota_mb: int} $values */
    public function saveSettings(array $values): void
    {
        $this->settings->set('mail_hostname', mb_strtolower(mb_trim($values['hostname'])));
        $this->settings->set('mail_webmail', mb_strtolower(mb_trim($values['webmail'])));
        $this->settings->set('mail_max_boxes', (string) max(1, min(100, $values['max_boxes'])));
        $this->settings->set('mail_quota_mb', (string) max(50, min(102400, $values['quota_mb'])));
    }

    public function enabled(): bool
    {
        return $this->hostname() !== '';
    }

    /** A new key for the mail agent. Only its hash is kept: it is shown once. */
    public function newToken(): string
    {
        $token = 'pml_'.bin2hex(random_bytes(24));
        $this->settings->set('mail_token_hash', hash('sha256', $token));

        return $token;
    }

    public function hasToken(): bool
    {
        return (string) $this->settings->get('mail_token_hash', '') !== '';
    }

    public function checkToken(?string $token): bool
    {
        $hash = (string) $this->settings->get('mail_token_hash', '');

        return $hash !== '' && is_string($token) && $token !== '' && hash_equals($hash, hash('sha256', $token));
    }

    /** @return array<string, mixed>|null what the agent last said, and whether it still answers */
    public function agent(): ?array
    {
        $report = json_decode((string) $this->settings->get('mail_report', ''), true);
        if (! is_array($report)) {
            return null;
        }
        $report['online'] = (int) ($report['at'] ?? 0) > time() - self::OFFLINE_AFTER;

        return $report;
    }

    /** The own domain of a site that works: email can only be given to a domain the person owns. */
    public function webDomainOf(Server $server): ?WebDomain
    {
        return WebDomain::query()->with('custom.allocation.node')->where('server_id', $server->id)
            ->whereNotNull('custom_domain_id')->orderBy('id')->get()
            ->first(fn (WebDomain $domain): bool => $domain->ready());
    }

    public function domainOf(Server $server): ?MailDomain
    {
        return MailDomain::query()->where('server_id', $server->id)->orderBy('id')->first();
    }

    /** @throws DisplayException */
    public function enable(Server $server): MailDomain
    {
        if (! $this->enabled()) {
            throw Fail::with('mail_unavailable');
        }
        $existing = $this->domainOf($server);
        if ($existing instanceof MailDomain) {
            return $existing;
        }
        $web = $this->webDomainOf($server);
        if (! $web instanceof WebDomain) {
            throw Fail::with('mail_domain_first');
        }
        if (MailDomain::query()->where('hostname', $web->hostname)->exists()) {
            throw Fail::with('mail_domain_taken');
        }

        return MailDomain::query()->create(['server_id' => $server->id, 'hostname' => $web->hostname]);
    }

    public function disable(Server $server): void
    {
        $ids = MailDomain::query()->where('server_id', $server->id)->pluck('id');
        MailBox::query()->whereIn('mail_domain_id', $ids)->delete();
        MailDomain::query()->whereIn('id', $ids)->delete();
    }

    /** @throws DisplayException */
    public function addBox(Server $server, string $local, string $password): MailBox
    {
        $domain = $this->domainOf($server);
        if (! $domain instanceof MailDomain) {
            throw Fail::with('mail_off');
        }
        $local = mb_strtolower(mb_trim($local));
        if (preg_match('/^[a-z0-9](?:[a-z0-9._-]{0,62}[a-z0-9])?$/', $local) !== 1 || str_contains($local, '..')) {
            throw Fail::with('mail_local');
        }
        if (MailBox::query()->where('server_id', $server->id)->count() >= $this->maxBoxes()) {
            throw Fail::with('mail_limit');
        }
        $address = $local.'@'.$domain->hostname;
        if (strlen($address) > 191 || MailBox::query()->where('address', $address)->exists()) {
            throw Fail::with('mail_exists');
        }
        $this->checkPassword($password);

        return MailBox::query()->create([
            'server_id' => $server->id,
            'mail_domain_id' => $domain->id,
            'local_part' => $local,
            'address' => $address,
            'password' => self::hash($password),
            'quota_mb' => $this->quotaMb(),
        ]);
    }

    /** @throws DisplayException */
    public function setPassword(MailBox $box, string $password): void
    {
        $this->checkPassword($password);
        $box->forceFill(['password' => self::hash($password)])->save();
    }

    /** @throws DisplayException */
    private function checkPassword(string $password): void
    {
        if (mb_strlen($password) < 8 || mb_strlen($password) > 128) {
            throw Fail::with('mail_password');
        }
        if (preg_match('/[\x00-\x1f\x7f]/', $password) === 1) {
            throw Fail::with('mail_password_chars');
        }
    }

    /** The password as Dovecot reads it: SHA512-CRYPT with a random salt. */
    public static function hash(string $password): string
    {
        $alphabet = './0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';
        $salt = '';
        for ($i = 0; $i < 16; $i++) {
            $salt .= $alphabet[random_int(0, 63)];
        }

        return '{SHA512-CRYPT}'.crypt($password, '$6$'.$salt.'$');
    }

    /**
     * The records the domain needs (MX, SPF, DKIM, DMARC), and with $check whether the DNS holds them: ok, missing,
     * wrong, unknown (no resolver answered) or pending (no DKIM key yet).
     *
     * @return list<array{type: string, name: string, content: string, priority: int|null, status: string|null}>
     */
    public function records(MailDomain $domain, bool $check = false): array
    {
        $host = $this->hostname();
        $name = $domain->hostname;
        $records = [
            ['type' => 'MX', 'name' => $name, 'content' => $host, 'priority' => 10, 'status' => null],
            ['type' => 'TXT', 'name' => $name, 'content' => 'v=spf1 mx ~all', 'priority' => null, 'status' => null],
            ['type' => 'TXT', 'name' => 'mail._domainkey.'.$name, 'content' => (string) $domain->dkim, 'priority' => null, 'status' => null],
            ['type' => 'TXT', 'name' => '_dmarc.'.$name, 'content' => 'v=DMARC1; p=quarantine; adkim=r; aspf=r', 'priority' => null, 'status' => null],
        ];
        if (! $check) {
            return $records;
        }

        $mx = $this->resolver->lookup($name, 'MX');
        $txt = $this->resolver->lookup($name, 'TXT');
        $dkim = $domain->dkim ? $this->resolver->lookup('mail._domainkey.'.$name, 'TXT') : null;
        $dmarc = $this->resolver->lookup('_dmarc.'.$name, 'TXT');

        $records[0]['status'] = self::state($mx, fn (string $value): bool => mb_rtrim(mb_strtolower((string) preg_replace('/^\d+\s+/', '', $value)), '.') === $host);
        $records[1]['status'] = $txt === null ? 'unknown' : self::state(
            array_values(array_filter($txt, fn (string $value): bool => str_starts_with(mb_strtolower($value), 'v=spf1'))),
            fn (string $value): bool => preg_match('/(^|\s)[+]?(mx|a:'.preg_quote($host, '/').')(\s|$)/i', $value) === 1,
        );
        $records[2]['status'] = $domain->dkim === null ? 'pending' : self::state(
            $dkim,
            fn (string $value): bool => self::dkimKey($value) !== '' && self::dkimKey($value) === self::dkimKey((string) $domain->dkim),
        );
        $records[3]['status'] = $dmarc === null ? 'unknown' : self::state(
            array_values(array_filter($dmarc, fn (string $value): bool => str_starts_with(mb_strtolower($value), 'v=dmarc1'))),
            fn (string $value): bool => true,
        );

        return $records;
    }

    /** @param list<string>|null $answers */
    private static function state(?array $answers, callable $right): string
    {
        if ($answers === null) {
            return 'unknown';
        }
        if ($answers === []) {
            return 'missing';
        }

        return collect($answers)->contains(fn (string $value): bool => $right($value)) ? 'ok' : 'wrong';
    }

    private static function dkimKey(string $record): string
    {
        return preg_match('/p=([A-Za-z0-9+\/=\s]+)/', $record, $match) === 1 ? (string) preg_replace('/\s+/', '', $match[1]) : '';
    }

    /**
     * What the mail agent serves: the domains whose site still owns them and is not suspended, and their mailboxes.
     *
     * @return array<string, mixed>
     */
    public function feed(): array
    {
        $owned = WebDomain::query()->whereNotNull('custom_domain_id')->get(['server_id', 'hostname'])
            ->mapWithKeys(fn (WebDomain $web): array => [$web->server_id.'|'.$web->hostname => true]);
        $domains = MailDomain::query()->with('server')->get()->filter(
            fn (MailDomain $domain): bool => $domain->server !== null && ! $domain->server->isSuspended() && isset($owned[$domain->server_id.'|'.$domain->hostname])
        );
        $ids = $domains->pluck('id')->all();
        $boxes = $ids !== [] ? MailBox::query()->whereIn('mail_domain_id', $ids)->orderBy('id')->get() : collect();

        return [
            'hostname' => $this->hostname(),
            'webmail' => $this->webmail(),
            'email' => (string) $this->settings->get('acme_email', ''),
            'domains' => $domains->pluck('hostname')->values()->all(),
            // Every address of the panel, so the agent can refuse to receive for one it does not serve right now.
            'known' => MailBox::query()->pluck('address')->values()->all(),
            'boxes' => $boxes->map(fn (MailBox $box): array => ['address' => $box->address, 'password' => $box->password, 'quota_mb' => $box->quota_mb])->values()->all(),
        ];
    }

    /** @param array<string, mixed> $report */
    public function saveReport(array $report): void
    {
        foreach ((array) ($report['dkim'] ?? []) as $hostname => $record) {
            if (is_string($record) && str_starts_with($record, 'v=DKIM1') && strlen($record) < 4096) {
                MailDomain::query()->where('hostname', (string) $hostname)
                    ->where(fn ($query) => $query->whereNull('dkim')->orWhere('dkim', '!=', $record))->update(['dkim' => $record]);
            }
        }
        foreach ((array) ($report['usage'] ?? []) as $address => $bytes) {
            if (is_numeric($bytes)) {
                MailBox::query()->where('address', (string) $address)->update(['used_bytes' => max(0, (int) $bytes)]);
            }
        }

        $keep = array_intersect_key($report, array_flip(['version', 'running', 'certificate', 'webmail_certificate', 'outbound_25', 'ip', 'errors']));
        $keep['errors'] = array_slice(array_map(fn ($error): string => mb_substr((string) $error, 0, 300), (array) ($keep['errors'] ?? [])), 0, 10);
        $keep['at'] = time();
        $this->settings->set('mail_report', (string) json_encode($keep));
    }
}
