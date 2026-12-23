<?php

declare(strict_types=1);

namespace ModernIndigo\Account\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use ModernIndigo\Account\Models\Passkey;
use ModernIndigo\Account\Services\Passkeys;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\User;

/** The passkeys of the person signed in, on their account page: the list, adding one, removing one. */
class PasskeyController
{
    public function __construct(private readonly Passkeys $passkeys) {}

    public function index(Request $request): JsonResponse
    {
        return new JsonResponse(['data' => $this->list($this->user($request))]);
    }

    /** @throws DisplayException */
    public function options(Request $request): JsonResponse
    {
        $user = $this->user($request);
        if ($this->passkeys->of($user)->count() >= Passkeys::MAX) {
            throw new DisplayException('An account can have at most '.Passkeys::MAX.' passkeys.');
        }

        return new JsonResponse($this->passkeys->registrationOptions($request, $user));
    }

    /** @throws DisplayException */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:64'],
            'id' => ['required', 'string', 'max:512'],
            'client_data' => ['required', 'string', 'max:8192'],
            'authenticator_data' => ['required', 'string', 'max:8192'],
            'public_key' => ['required', 'string', 'max:4096'],
            'algorithm' => ['required', 'integer'],
            'transports' => ['nullable', 'array', 'max:6'],
            'transports.*' => ['string', 'max:16'],
        ]);
        $user = $this->user($request);
        $passkey = $this->passkeys->register($request, $user, $data);
        Activity::event('user:passkey.create')->subject($passkey)->property('name', $passkey->name)->log();

        return new JsonResponse(['data' => $this->list($user)]);
    }

    public function destroy(Request $request, int $passkey): JsonResponse
    {
        $user = $this->user($request);
        $model = Passkey::query()->where('user_id', $user->id)->where('id', $passkey)->firstOrFail();
        $model->delete();
        Activity::event('user:passkey.delete')->subject($model)->property('name', $model->name)->log();

        return new JsonResponse(['data' => $this->list($user)]);
    }

    /** @return array<int, array{id: int, name: string, site: string, created_at: string|null, last_used_at: string|null}> */
    private function list(User $user): array
    {
        $list = [];
        foreach ($this->passkeys->of($user) as $passkey) {
            $list[] = [
                'id' => $passkey->id,
                'name' => $passkey->name,
                'site' => $passkey->rp_id,
                'created_at' => $passkey->created_at?->toAtomString(),
                'last_used_at' => $passkey->last_used_at?->toAtomString(),
            ];
        }

        return $list;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
