<?php

declare(strict_types=1);

namespace ModernIndigo\Notify\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use ModernIndigo\Notify\Models\PushSubscription;
use ModernIndigo\Notify\Services\WebPush;
use Pterodactyl\Models\User;

/** The notifications on the devices of the person (phone, computer): the key of the panel, on or off, a test. */
class PushController
{
    public function __construct(private readonly WebPush $push) {}

    public function show(Request $request): JsonResponse
    {
        return new JsonResponse([
            'public_key' => $this->push->publicKey(),
            'devices' => PushSubscription::query()->where('user_id', $this->user($request)->id)->count(),
        ]);
    }

    public function subscribe(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:1000', 'url', 'starts_with:https://'],
            'keys.p256dh' => ['required', 'string', 'max:200'],
            'keys.auth' => ['required', 'string', 'max:100'],
        ]);
        if (strlen(WebPush::base64UrlDecode($data['keys']['p256dh'])) !== 65) {
            throw ValidationException::withMessages(['keys.p256dh' => 'The keys of this device are not valid.']);
        }

        PushSubscription::query()->updateOrCreate(
            ['endpoint_hash' => hash('sha256', $data['endpoint'])],
            [
                'user_id' => $user->id,
                'endpoint' => $data['endpoint'],
                'p256dh' => $data['keys']['p256dh'],
                'auth' => $data['keys']['auth'],
                'device' => Str::limit((string) $request->userAgent(), 115, ''),
            ],
        );

        return new JsonResponse(['devices' => PushSubscription::query()->where('user_id', $user->id)->count()]);
    }

    public function unsubscribe(Request $request): Response
    {
        $endpoint = (string) $request->input('endpoint', '');
        PushSubscription::query()->where('user_id', $this->user($request)->id)->where('endpoint_hash', hash('sha256', $endpoint))->delete();

        return response()->noContent();
    }

    public function test(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $french = str_starts_with((string) $user->language, 'fr');
        $sent = $this->push->toUser(
            $user->id,
            $french ? 'Notifications activées' : 'Notifications are on',
            $french ? 'Vous serez prévenu ici quand un de vos serveurs plante ou redémarre.' : 'You will be told here when one of your servers crashes or restarts.',
            '/',
            'success',
        );
        if ($sent === 0) {
            return new JsonResponse(['message' => 'No device got the test: turn the notifications on again on this device.'], 422);
        }

        return new JsonResponse(['sent' => $sent]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
