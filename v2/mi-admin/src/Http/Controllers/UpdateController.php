<?php

declare(strict_types=1);

namespace ModernIndigo\Admin\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use ModernIndigo\Admin\Services\ThemeVersion;
use ModernIndigo\Admin\Services\Updater;

/** The block "Update" of the overview: versions, the button and the progress of an update. */
class UpdateController
{
    /** The extensions the installer of the theme puts on a 2.0 panel. */
    public const array EXTENSIONS = ['modern-indigo', 'mi-shop', 'mi-support', 'mi-web', 'mi-vps', 'mi-assistant', 'mi-lang', 'mi-admin', 'mi-notify', 'mi-files', 'mi-account', 'mi-game', 'mi-pma', 'mi-landing', 'mi-install'];

    public function __construct(private readonly ThemeVersion $versions, private readonly Updater $updater) {}

    public function status(): JsonResponse
    {
        return new JsonResponse([
            'theme' => $this->versions->status(),
            'panel' => (string) config('app.version'),
            'updater' => $this->updater->status(),
            'extensions' => $this->extensions(),
        ]);
    }

    /**
     * Each extension of the theme: missing, off, or on; with the error the panel noted when it would not start, so a
     * page that disappeared (the shop, the assistant…) says why.
     *
     * @return list<array{id: string, state: string, version: string|null, error: string|null}>
     */
    private function extensions(): array
    {
        $rows = DB::table('extensions')->whereIn('identifier', self::EXTENSIONS)->get(['identifier', 'version', 'enabled', 'error'])->keyBy('identifier');

        return array_map(function (string $id) use ($rows): array {
            $row = $rows->get($id);
            if ($row === null) {
                return ['id' => $id, 'state' => 'missing', 'version' => null, 'error' => null];
            }
            $error = is_string($row->error) && $row->error !== '' ? mb_substr($row->error, 0, 500) : null;

            return [
                'id' => $id,
                'state' => $error !== null ? 'error' : ((bool) $row->enabled ? 'on' : 'off'),
                'version' => is_string($row->version) ? $row->version : null,
                'error' => $error,
            ];
        }, self::EXTENSIONS);
    }

    /** Asks the service of the server to run the update. */
    public function start(): JsonResponse
    {
        if (! $this->updater->available()) {
            return new JsonResponse(['error' => 'unavailable'], 409);
        }
        if (! $this->updater->request()) {
            return new JsonResponse(['error' => 'busy'], 409);
        }

        return $this->status();
    }

    /** Looks at GitHub again now, instead of the answer kept for half an hour. */
    public function check(): JsonResponse
    {
        $installed = $this->versions->installed();
        $this->versions->forget($installed['repo'], $installed['branch']);

        return $this->status();
    }
}
