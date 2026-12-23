<?php

declare(strict_types=1);

namespace ModernIndigo\Web\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use ModernIndigo\Web\Models\MailBox;
use ModernIndigo\Web\Models\MailDomain;
use ModernIndigo\Web\Services\MailHosting;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Server;

/** The "Email" page of a site: turning email on for its own domain, its DNS records, and its mailboxes. */
class MailController
{
    use Guards;

    public function __construct(private readonly MailHosting $mail) {}

    public function index(Request $request, Server $server): JsonResponse
    {
        $this->allow($request, $server, 'allocation.read');

        return new JsonResponse($this->payload($server, false));
    }

    public function check(Request $request, Server $server): JsonResponse
    {
        $this->allow($request, $server, 'allocation.read');

        return new JsonResponse($this->payload($server, true));
    }

    public function enable(Request $request, Server $server): JsonResponse
    {
        $this->allow($request, $server, 'allocation.create');
        $domain = $this->mail->enable($server);
        Activity::event('server:mail.enable')->subject($server)->property('domain', $domain->hostname)->log();

        return new JsonResponse($this->payload($server, false));
    }

    public function disable(Request $request, Server $server): JsonResponse
    {
        $this->allow($request, $server, 'allocation.delete');
        $domain = $this->mail->domainOf($server);
        $this->mail->disable($server);
        if ($domain instanceof MailDomain) {
            Activity::event('server:mail.disable')->subject($server)->property('domain', $domain->hostname)->log();
        }

        return new JsonResponse($this->payload($server, false));
    }

    public function store(Request $request, Server $server): JsonResponse
    {
        $this->allow($request, $server, 'allocation.create');
        $data = $request->validate(['local' => ['required', 'string', 'max:64'], 'password' => ['required', 'string', 'min:8', 'max:128']]);
        $box = $this->mail->addBox($server, $data['local'], $data['password']);
        Activity::event('server:mail.box-create')->subject($server)->property('address', $box->address)->log();

        return new JsonResponse($this->payload($server, false));
    }

    public function password(Request $request, Server $server, int $box): JsonResponse
    {
        $this->allow($request, $server, 'allocation.update');
        $data = $request->validate(['password' => ['required', 'string', 'min:8', 'max:128']]);
        $model = MailBox::query()->where('server_id', $server->id)->findOrFail($box);
        $this->mail->setPassword($model, $data['password']);
        Activity::event('server:mail.box-password')->subject($server)->property('address', $model->address)->log();

        return new JsonResponse($this->payload($server, false));
    }

    public function delete(Request $request, Server $server, int $box): JsonResponse
    {
        $this->allow($request, $server, 'allocation.delete');
        $model = MailBox::query()->where('server_id', $server->id)->findOrFail($box);
        $model->delete();
        Activity::event('server:mail.box-delete')->subject($server)->property('address', $model->address)->log();

        return new JsonResponse($this->payload($server, false));
    }

    /** @return array<string, mixed> */
    private function payload(Server $server, bool $check): array
    {
        $domain = $this->mail->domainOf($server);
        $web = $domain instanceof MailDomain ? null : $this->mail->webDomainOf($server);
        $agent = $this->mail->agent();

        return [
            'available' => $this->mail->enabled(),
            'online' => (bool) ($agent['online'] ?? false),
            'hostname' => $this->mail->hostname(),
            'webmail' => $this->mail->webmail() !== '' ? 'https://'.$this->mail->webmail() : null,
            'max' => $this->mail->maxBoxes(),
            'quota_mb' => $this->mail->quotaMb(),
            'candidate' => $web?->hostname,
            'domain' => $domain instanceof MailDomain ? [
                'hostname' => $domain->hostname,
                'dkim_ready' => $domain->dkim !== null,
                'records' => $this->mail->records($domain, $check),
            ] : null,
            'boxes' => MailBox::query()->where('server_id', $server->id)->orderBy('address')->get()
                ->map(fn (MailBox $box): array => [
                    'id' => $box->id,
                    'address' => $box->address,
                    'quota_mb' => $box->quota_mb,
                    'used_bytes' => $box->used_bytes,
                    'created_at' => $box->created_at?->toAtomString(),
                ])->values()->all(),
        ];
    }
}
