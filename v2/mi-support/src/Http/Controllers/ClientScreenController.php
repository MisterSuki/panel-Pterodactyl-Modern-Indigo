<?php

namespace ModernIndigo\Support\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use ModernIndigo\Support\Services\ScreenShareService;
use Pterodactyl\Facades\Activity;

/**
 * The side of the person: is somebody of the staff asking to see the screen? Then yes (with the description of the
 * connection of their browser), no, or stop.
 */
class ClientScreenController
{
    public function __construct(private readonly ScreenShareService $screens) {}

    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->screens->touch($user->id);

        return new JsonResponse(['data' => $this->screens->forUser($this->screens->get($user->id))]);
    }

    public function offer(Request $request): Response
    {
        $request->validate(['sdp' => ['required', 'string', 'max:' . ScreenShareService::MAX_SDP]]);
        $this->screens->offer($request->user(), (string) $request->input('sdp'));
        Activity::event('user:screen.share')->log();

        return response()->noContent();
    }

    public function decline(Request $request): Response
    {
        $this->screens->decline($request->user());
        Activity::event('user:screen.decline')->log();

        return response()->noContent();
    }

    public function stop(Request $request): Response
    {
        $user = $request->user();
        $session = $this->screens->get($user->id);
        if ($session && in_array($session['state'], ['requested', 'offered', 'connected'], true)) {
            $this->screens->stop($user->id);
            if ($session['state'] !== 'requested') {
                Activity::event('user:screen.stop')->log();
            }
        }

        return response()->noContent();
    }
}
