<?php

declare(strict_types=1);

namespace ModernIndigo\Notify\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use ModernIndigo\Notify\Services\Notifier;
use Pterodactyl\Models\User;

/** The bell: the messages of the person, read, removed. */
class NotificationController
{
    public function __construct(private readonly Notifier $notifier) {}

    public function index(Request $request): JsonResponse
    {
        return new JsonResponse($this->notifier->forUser($this->user($request)));
    }

    public function read(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $this->notifier->markRead($user, $this->ids($request));

        return new JsonResponse($this->notifier->forUser($user));
    }

    public function hide(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $this->notifier->hide($user, $this->ids($request));

        return new JsonResponse($this->notifier->forUser($user));
    }

    /** @return list<int>|null */
    private function ids(Request $request): ?array
    {
        $data = $request->validate(['ids' => ['nullable', 'array', 'max:100'], 'ids.*' => ['integer']]);

        return isset($data['ids']) ? array_values(array_map('intval', $data['ids'])) : null;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
