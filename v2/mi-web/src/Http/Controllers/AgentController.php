<?php

declare(strict_types=1);

namespace ModernIndigo\Web\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use ModernIndigo\Web\Services\MailHosting;
use ModernIndigo\Web\Services\WebHostingService;
use Pterodactyl\Models\Node;

/**
 * What the agents ask. The web agent of a node signs in with the token of Wings (checked by the panel's own daemon
 * middleware), so it only ever sees the sites of its node. The mail agent signs in with its own key.
 */
class AgentController
{
    public function sites(Request $request, WebHostingService $web): JsonResponse
    {
        return new JsonResponse($web->feed($this->node($request)));
    }

    public function sitesStatus(Request $request, WebHostingService $web): JsonResponse
    {
        $data = $request->validate([
            'version' => ['required', 'string', 'max:16'],
            'domains' => ['present', 'array', 'max:5000'],
            'domains.*.hostname' => ['required', 'string', 'max:191'],
            'domains.*.ssl' => ['required', 'string', 'max:16'],
            'domains.*.error' => ['nullable', 'string', 'max:1000'],
        ]);
        $web->saveReport($this->node($request), $data['domains'], $data['version']);

        return new JsonResponse([]);
    }

    public function mailFeed(Request $request, MailHosting $mail): JsonResponse
    {
        abort_unless($mail->checkToken($request->bearerToken()), 403);

        return new JsonResponse($mail->feed());
    }

    public function mailReport(Request $request, MailHosting $mail): JsonResponse
    {
        abort_unless($mail->checkToken($request->bearerToken()), 403);
        $data = $request->validate([
            'version' => ['nullable', 'string', 'max:32'],
            'running' => ['nullable', 'boolean'],
            'certificate' => ['nullable', 'boolean'],
            'webmail_certificate' => ['nullable', 'boolean'],
            'outbound_25' => ['nullable', 'boolean'],
            'ip' => ['nullable', 'ip'],
            'errors' => ['nullable', 'array', 'max:20'],
            'errors.*' => ['string', 'max:1000'],
            'dkim' => ['nullable', 'array', 'max:5000'],
            'dkim.*' => ['string', 'max:4096'],
            'usage' => ['nullable', 'array', 'max:50000'],
            'usage.*' => ['integer', 'min:0'],
        ]);
        $mail->saveReport($data);

        return new JsonResponse(['ok' => true]);
    }

    private function node(Request $request): Node
    {
        $node = $request->attributes->get('node');
        abort_unless($node instanceof Node, 403);

        return $node;
    }
}
