<?php

declare(strict_types=1);

namespace ModernIndigo\Account\Http\Controllers;

use Illuminate\Auth\Events\Failed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use ModernIndigo\Account\Services\Passkeys;
use Pterodactyl\Contracts\Users\CompletesLogins;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Facades\Activity;

/**
 * Signing in with a passkey, from the login page (/passkey/options, then /passkey/login). The device checked the face,
 * finger or PIN of the person: a passkey is already two factors, so no code is asked after it.
 */
class PasskeyLoginController
{
    public function __construct(private readonly Passkeys $passkeys) {}

    public function options(Request $request): JsonResponse
    {
        return new JsonResponse($this->passkeys->loginOptions($request));
    }

    /** @throws DisplayException */
    public function login(Request $request, CompletesLogins $logins): JsonResponse
    {
        $data = $request->validate([
            'id' => ['required', 'string', 'max:512'],
            'client_data' => ['required', 'string', 'max:8192'],
            'authenticator_data' => ['required', 'string', 'max:8192'],
            'signature' => ['required', 'string', 'max:2048'],
            'user_handle' => ['nullable', 'string', 'max:512'],
        ]);

        try {
            $user = $this->passkeys->login($request, $data);
        } catch (DisplayException $exception) {
            Event::dispatch(new Failed('web', null, ['passkey' => mb_substr($data['id'], 0, 32)]));

            throw $exception;
        }

        Activity::event('auth:passkey')->withRequestMetadata()->subject($user)->log();

        return new JsonResponse(['data' => $logins->establish($user)->toResponseData()]);
    }
}
