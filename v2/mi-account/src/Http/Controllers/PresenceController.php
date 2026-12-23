<?php

declare(strict_types=1);

namespace ModernIndigo\Account\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use ModernIndigo\Account\Services\Presence;
use Pterodactyl\Models\User;

/** Where people are on the panel: told by their browser, read by the administration. */
class PresenceController
{
    public function __construct(private readonly Presence $presence) {}

    public function store(Request $request): JsonResponse
    {
        $request->validate(['path' => ['required', 'string', 'max:300']]);
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $this->presence->record($user, (string) $request->input('path'));

        return new JsonResponse(['ok' => true]);
    }

    public function online(): JsonResponse
    {
        return new JsonResponse(['data' => $this->presence->online()]);
    }

    public function user(int $user): JsonResponse
    {
        return new JsonResponse($this->presence->of(User::query()->where('id', $user)->firstOrFail()));
    }
}
