<?php

declare(strict_types=1);

namespace ModernIndigo\Game\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use ModernIndigo\Game\Models\BackupPlan;
use ModernIndigo\Game\Services\AutoBackups;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/** The automatic backups of a server, on its Backups page. Setting them up is making backups: same permission. */
class BackupPlanController
{
    public function __construct(private readonly AutoBackups $backups) {}

    public function show(Request $request, Server $server): JsonResponse
    {
        $this->allowed($request, $server, 'backup.read');

        return new JsonResponse(['plan' => $this->present(BackupPlan::forServer($server)), 'limit' => (int) $server->backup_limit]);
    }

    public function update(Request $request, Server $server): JsonResponse
    {
        $this->allowed($request, $server, 'backup.create');
        $data = $request->validate([
            'enabled' => ['sometimes', 'boolean'],
            'frequency' => ['required', 'string', Rule::in(array_keys(AutoBackups::FREQUENCIES))],
            'hour' => ['nullable', 'integer', 'between:0,23'],
            'keep' => ['required', 'integer', 'min:1', 'max:1000'],
            'ignored' => ['nullable', 'string', 'max:2000'],
        ]);
        $plan = $this->backups->save($server, $data);

        Activity::event('server:backup.auto-update')->subject($server)
            ->property(['enabled' => $plan->enabled, 'frequency' => AutoBackups::frequencyName($plan->interval_hours), 'keep' => $plan->keep])
            ->log();

        return new JsonResponse(['plan' => $this->present($plan), 'limit' => (int) $server->backup_limit]);
    }

    public function destroy(Request $request, Server $server): JsonResponse
    {
        $this->allowed($request, $server, 'backup.create');
        BackupPlan::query()->where('server_id', $server->id)->delete();
        Activity::event('server:backup.auto-delete')->subject($server)->log();

        return new JsonResponse(['plan' => null, 'limit' => (int) $server->backup_limit]);
    }

    /** @return array<string, mixed>|null */
    private function present(?BackupPlan $plan): ?array
    {
        if ($plan === null) {
            return null;
        }

        return [
            'enabled' => $plan->enabled,
            'frequency' => AutoBackups::frequencyName($plan->interval_hours),
            'hour' => $plan->at_hour,
            'keep' => $plan->keep,
            'ignored' => $plan->ignored,
            'next_run_at' => $plan->enabled ? $plan->next_run_at?->toIso8601String() : null,
            'last_run_at' => $plan->last_run_at?->toIso8601String(),
            'last_error' => $plan->last_error,
        ];
    }

    private function allowed(Request $request, Server $server, string $permission): void
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->can($permission, $server), 403);
    }
}
