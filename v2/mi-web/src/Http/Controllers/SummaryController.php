<?php

declare(strict_types=1);

namespace ModernIndigo\Web\Http\Controllers;

use Illuminate\Http\JsonResponse;
use ModernIndigo\Web\Models\Zone;
use ModernIndigo\Web\Services\CustomDomainService;
use ModernIndigo\Web\Services\MailHosting;

/** What the menu of a server needs to know: whether there is anything to show on "Domains" and "Email". */
class SummaryController
{
    public function __invoke(CustomDomainService $custom, MailHosting $mail): JsonResponse
    {
        return new JsonResponse([
            'subdomains' => Zone::query()->where('available', true)->exists() || $custom->enabled(),
            'mail' => $mail->enabled(),
        ]);
    }
}
