<?php

declare(strict_types=1);

namespace ModernIndigo\Web\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use ModernIndigo\Web\Models\Zone;
use ModernIndigo\Web\Services\CustomDomainService;
use ModernIndigo\Web\Services\MailHosting;
use ModernIndigo\Web\Services\WebsiteService;
use Pterodactyl\Models\User;

/** What the menu of a server needs to know: whether there is anything to show on "Domains" and "Email". */
class SummaryController
{
    public function __invoke(Request $request, CustomDomainService $custom, MailHosting $mail, WebsiteService $websites): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $eggs = $websites->kinds()->pluck('id')->all();

        return new JsonResponse([
            'subdomains' => Zone::query()->where('available', true)->exists() || $custom->enabled(),
            'mail' => $mail->enabled(),
            // "Websites" shows in the top bar only for people who have one.
            'websites' => $eggs !== [] && $user->accessibleServers()->whereIn('servers.egg_id', $eggs)->exists(),
        ]);
    }
}
