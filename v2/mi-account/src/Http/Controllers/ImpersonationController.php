<?php

declare(strict_types=1);

namespace ModernIndigo\Account\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\TransientToken;
use ModernIndigo\Account\Services\Impersonation;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Models\User;

/** "Sign in as this user" of the administration, and the way back. */
class ImpersonationController
{
    public function __construct(private readonly Impersonation $impersonation) {}

    /** @throws DisplayException */
    public function start(Request $request, int $user): JsonResponse
    {
        $admin = $request->user();
        abort_unless($admin instanceof User, 401);
        // Only from the panel in a browser: an API key cannot open a session as someone else.
        $token = $admin->currentAccessToken();
        abort_if($token !== null && ! $token instanceof TransientToken, 403, 'This is only possible from the panel, not with an API key.');
        abort_unless($request->hasSession(), 403, 'This is only possible from the panel.');

        $this->impersonation->start($request, $admin, User::query()->where('id', $user)->firstOrFail());

        return new JsonResponse(['redirect' => '/']);
    }

    /** Whose account this is, when an administrator opened it. */
    public function status(Request $request): JsonResponse
    {
        $admin = $this->impersonation->admin($request);

        return new JsonResponse(['active' => $admin instanceof User, 'admin' => $admin?->username]);
    }

    public function stop(Request $request): JsonResponse
    {
        abort_unless($request->hasSession(), 403);

        return new JsonResponse(['redirect' => $this->impersonation->stop($request)]);
    }
}
