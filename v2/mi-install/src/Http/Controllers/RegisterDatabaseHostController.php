<?php

declare(strict_types=1);

namespace ModernIndigo\Install\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use ModernIndigo\Install\Services\DatabaseHostCommand;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Facades\Activity;
use Throwable;

/**
 * Called by the installer of the theme on the machine of the databases, with no session: the token of the command
 * (made by a root administrator, one hour) is the proof.
 */
class RegisterDatabaseHostController
{
    public function __construct(private readonly DatabaseHostCommand $command) {}

    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'regex:/^[A-Za-z0-9]{48}$/'],
            'address' => ['required', 'string', 'max:191', 'regex:/^[A-Za-z0-9.\-:]+$/'],
            'password' => ['required', 'string', 'regex:/^[A-Za-z0-9]{32,64}$/'],
        ]);

        try {
            $host = $this->command->register($data['token'], $data['address'], $data['password']);
        } catch (DisplayException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], 422);
        }

        try {
            Activity::event('admin:database-host.install')->property('host', $host->host)->log();
        } catch (Throwable $exception) {
            report($exception);
        }

        return new JsonResponse(['id' => $host->id, 'name' => $host->name, 'host' => $host->host]);
    }
}
