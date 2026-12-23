<?php

declare(strict_types=1);

namespace ModernIndigo\Notify\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use ModernIndigo\Notify\Services\StatusPage;
use ModernIndigo\Notify\Services\StatusTexts;
use Pterodactyl\Models\User;

/** The public status page (no account needed), when the administration opened it. */
class StatusPageController
{
    public function __construct(private readonly StatusPage $status) {}

    public function __invoke(Request $request): View
    {
        abort_unless($this->status->enabled(), 404);
        $user = $request->user();

        return view('ext-mi-notify::status', array_merge($this->status->build(), [
            'viewer' => $user instanceof User ? $user : null,
            't' => StatusTexts::for($user instanceof User ? $user->language : null, $request->getPreferredLanguage(['en', 'fr'])),
        ]));
    }
}
