<?php

declare(strict_types=1);

namespace ModernIndigo\Pma\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use ModernIndigo\Pma\Services\PmaConfig;
use ModernIndigo\Pma\Services\SignOn;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Database;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Throwable;

/** The phpMyAdmin buttons of the Databases page of a server. */
class DatabaseController
{
    public function __construct(private readonly PmaConfig $config, private readonly SignOn $signOn) {}

    public function index(Request $request, Server $server): JsonResponse
    {
        $user = $this->user($request);
        abort_unless($user->can('database.read', $server), 403);

        $databases = Database::query()->with('host')->where('server_id', $server->id)->orderBy('database')->get()
            ->map(fn (Database $database): array => ['id' => $database->id, 'name' => (string) $database->database, 'username' => (string) $database->username, 'host' => (string) $database->host->name])
            ->values()->all();

        return new JsonResponse([
            'enabled' => $this->config->enabled(),
            // Opening the database signed in is as powerful as seeing its password, so it needs the same permission.
            'can_open' => $user->can('database.view_password', $server),
            'databases' => $databases,
        ]);
    }

    /** A one-minute, single-use link that opens the database in phpMyAdmin already signed in. */
    // The parameter is {id}, not {database}: Pterodactyl 2.0 turns every {database} of a route into a Database model.
    public function open(Request $request, Server $server, int|string $id): JsonResponse
    {
        $user = $this->user($request);
        abort_unless($user->can('database.view_password', $server), 403);
        $model = Database::query()->where('server_id', $server->id)->find((int) $id);
        abort_unless($model instanceof Database && $this->config->enabled(), 404, 'phpMyAdmin is not available for this database.');

        try {
            $url = $this->signOn->issue($model);
        } catch (Throwable $exception) {
            // Said in plain words instead of "An unexpected error was encountered": to a root administrator with the
            // reason, to anybody else with where to find it. The full error is in storage/logs, when it can be written.
            $this->report($exception);
            throw new DisplayException($user->root_admin
                ? 'phpMyAdmin: '.$exception->getMessage()
                : 'phpMyAdmin could not be opened. The administrator will find why in the logs of the panel.');
        }

        // The log entry is a bonus: it never stops the button.
        try {
            Activity::event('server:database.phpmyadmin')->subject($server)->subject($model)->property('name', $model->database)->log();
        } catch (Throwable $exception) {
            $this->report($exception);
        }

        return new JsonResponse(['url' => $url]);
    }

    /**
     * Writes the error to the log of the panel. A log the panel cannot write (a file of storage/logs left to root by a
     * command) must not turn the answer into "An unexpected error was encountered".
     */
    private function report(Throwable $exception): void
    {
        try {
            report($exception);
        } catch (Throwable) {
        }
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
