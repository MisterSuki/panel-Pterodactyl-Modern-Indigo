<?php

declare(strict_types=1);

namespace ModernIndigo\Web\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use ModernIndigo\Web\Models\MailBox;
use ModernIndigo\Web\Models\MailDomain;
use ModernIndigo\Web\Services\MailHosting;

/** The mail server: its names, the limits of the sites, its agent and the key the agent signs in with. */
class AdminMailController
{
    public function __construct(private readonly MailHosting $mail) {}

    public function index(): JsonResponse
    {
        return new JsonResponse([
            'hostname' => $this->mail->hostname(),
            'webmail' => $this->mail->webmail(),
            'max_boxes' => $this->mail->maxBoxes(),
            'quota_mb' => $this->mail->quotaMb(),
            'has_token' => $this->mail->hasToken(),
            'agent' => $this->mail->agent(),
            'domains' => MailDomain::query()->count(),
            'boxes' => MailBox::query()->count(),
            'agent_url' => rtrim(url('/'), '/'),
        ]);
    }

    public function settings(Request $request): JsonResponse
    {
        $hostname = ['nullable', 'string', 'max:191', 'regex:/^(?=.{4,191}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i'];
        $data = $request->validate([
            'hostname' => $hostname,
            'webmail' => $hostname,
            'max_boxes' => ['required', 'integer', 'min:1', 'max:100'],
            'quota_mb' => ['required', 'integer', 'min:50', 'max:102400'],
        ]);
        $this->mail->saveSettings([
            'hostname' => (string) ($data['hostname'] ?? ''),
            'webmail' => (string) ($data['webmail'] ?? ''),
            'max_boxes' => (int) $data['max_boxes'],
            'quota_mb' => (int) $data['quota_mb'],
        ]);

        return $this->index();
    }

    /** A new key for the agent, shown once. The old one stops working. */
    public function token(): JsonResponse
    {
        return new JsonResponse(['token' => $this->mail->newToken()]);
    }
}
