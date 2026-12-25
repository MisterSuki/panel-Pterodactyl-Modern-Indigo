<?php

declare(strict_types=1);

namespace ModernIndigo\Install\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use ModernIndigo\Install\Services\NodeCommand;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Facades\Activity;
use Throwable;

/**
 * Called by the installer of the theme on the machine of a new node, with no session: the token of the command (made by
 * a root administrator, one hour) is the proof.
 */
class RegisterNodeController
{
    public function __construct(private readonly NodeCommand $command) {}

    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'regex:/^[A-Za-z0-9]{48}$/'],
            'address' => ['required', 'string', 'max:191', 'regex:/^[A-Za-z0-9.\-:]+$/'],
            'memory' => ['required', 'integer', 'min:1'],
            'disk' => ['required', 'integer', 'min:1'],
        ]);

        try {
            $result = $this->command->register($data['token'], $data['address'], (int) $data['memory'], (int) $data['disk']);
        } catch (DisplayException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], 422);
        }

        try {
            Activity::event('admin:node.install-wings')->property('host', $data['address'])->log();
        } catch (Throwable $exception) {
            report($exception);
        }

        return new JsonResponse($result);
    }
}
