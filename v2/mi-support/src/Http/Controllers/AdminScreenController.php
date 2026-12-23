<?php

namespace ModernIndigo\Support\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use ModernIndigo\Support\Services\ScreenShareService;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\User;

/**
 * The staff side of the screen sharing: ask, follow, answer the offer of the person, stop. The admin API of 2.0 is for
 * root administrators only.
 */
class AdminScreenController
{
    public function __construct(private readonly ScreenShareService $screens) {}

    public function request(Request $request, int $user): JsonResponse
    {
        $target = User::query()->findOrFail($user);
        $session = $this->screens->request($target, $request->user());
        Activity::event('admin:screen.request')->subject($target)->property('username', $target->username)->log();

        return new JsonResponse(['data' => $this->screens->forAdmin($session)], 201);
    }

    public function show(Request $request, int $user): JsonResponse
    {
        $session = $this->screens->get($user);
        if ($session && $session['admin_id'] !== $request->user()->id) {
            $session = null;
        }

        return new JsonResponse(['data' => $this->screens->forAdmin($session)]);
    }

    public function answer(Request $request, int $user): Response
    {
        $request->validate(['id' => ['required', 'string', 'max:64'], 'sdp' => ['required', 'string', 'max:' . ScreenShareService::MAX_SDP]]);
        $this->screens->answer($user, $request->user(), (string) $request->input('id'), (string) $request->input('sdp'));

        return response()->noContent();
    }

    public function stop(Request $request, int $user): Response
    {
        $this->screens->stop($user, $request->user());

        return response()->noContent();
    }
}
