<?php

declare(strict_types=1);

namespace ModernIndigo\Notify\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use ModernIndigo\Notify\Models\PanelNotification;
use ModernIndigo\Notify\Models\StatusMaintenance;
use ModernIndigo\Notify\Services\Notifier;
use ModernIndigo\Notify\Services\StatusPage;

/**
 * The administration of the announcements (in the bell of every user, and on the status page when public), of the
 * maintenances, and of the status page itself.
 */
class AdminAnnouncementController
{
    public function __construct(private readonly Notifier $notifier, private readonly StatusPage $status) {}

    public function index(): JsonResponse
    {
        $announcements = PanelNotification::query()->whereNull('user_id')->orderByDesc('created_at')->limit(50)->get()
            ->map(fn (PanelNotification $n) => [
                'id' => $n->id,
                'kind' => $n->kind,
                'title' => $n->title,
                'body' => $n->body,
                'url' => $n->url,
                'public' => $n->public,
                'created_at' => $n->created_at?->toAtomString(),
            ]);
        $maintenances = StatusMaintenance::query()->where('ends_at', '>=', now()->subDays(30))->orderByDesc('starts_at')->limit(50)->get()
            ->map(fn (StatusMaintenance $m) => [
                'id' => $m->id,
                'title' => $m->title,
                'body' => $m->body,
                'starts_at' => $m->starts_at->toAtomString(),
                'ends_at' => $m->ends_at->toAtomString(),
                'components' => array_values((array) $m->components),
                'state' => $m->isActive() ? 'active' : ($m->isUpcoming() ? 'upcoming' : 'over'),
            ]);

        return new JsonResponse([
            'announcements' => $announcements,
            'maintenances' => $maintenances,
            'components' => $this->status->components(),
            'status' => $this->status->config(),
            'timezone' => (string) config('app.timezone'),
        ]);
    }

    public function store(Request $request): Response
    {
        $data = $request->validate([
            'kind' => ['required', 'string', 'in:info,maintenance,update,warning,success,danger'],
            'title' => ['required', 'string', 'max:191'],
            'body' => ['nullable', 'string', 'max:2000'],
            'url' => ['nullable', 'string', 'max:500', 'regex:#^(https?://|/)#i'],
            'public' => ['sometimes', 'boolean'],
        ]);
        $this->notifier->broadcast($data['kind'], $data['title'], $data['body'] ?? null, $data['url'] ?? null, (bool) ($data['public'] ?? false));

        return response()->noContent();
    }

    public function destroy(int $id): Response
    {
        PanelNotification::query()->whereNull('user_id')->where('id', $id)->delete();

        return response()->noContent();
    }

    public function saveStatus(Request $request): JsonResponse
    {
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'title' => ['nullable', 'string', 'max:80'],
            'show_nodes' => ['required', 'boolean'],
            'show_vps' => ['required', 'boolean'],
        ]);
        $this->status->save((bool) $data['enabled'], (string) ($data['title'] ?? ''), (bool) $data['show_nodes'], (bool) $data['show_vps']);

        return new JsonResponse($this->status->config());
    }

    /**
     * Plans a maintenance (or starts one now): the status page shows it, and what it concerns shows "Maintenance"
     * instead of a failure while it runs. Every user can be told in the bell.
     */
    public function storeMaintenance(Request $request): Response
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:191'],
            'body' => ['nullable', 'string', 'max:2000'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date'],
            'components' => ['required', 'array', 'min:1'],
            'components.*' => ['string', Rule::in(array_keys($this->status->components()))],
            'notify' => ['sometimes', 'boolean'],
        ]);

        $timezone = (string) config('app.timezone');
        $start = Carbon::parse($data['starts_at'], $timezone);
        $end = Carbon::parse($data['ends_at'], $timezone);
        if ($end->lte($start)) {
            throw ValidationException::withMessages(['ends_at' => 'The end of the maintenance must come after its start.']);
        }

        StatusMaintenance::query()->create([
            'title' => $data['title'],
            'body' => $data['body'] ?? null,
            'starts_at' => $start,
            'ends_at' => $end,
            'components' => array_values(array_unique($data['components'])),
        ]);

        if ((bool) ($data['notify'] ?? false)) {
            $when = $start->format('d/m H:i').' → '.($end->isSameDay($start) ? $end->format('H:i') : $end->format('d/m H:i'));
            $body = trim(($data['body'] ?? '')."\n".$when);
            $this->notifier->broadcast('maintenance', $data['title'], $body, $this->status->enabled() ? '/status' : null, false);
        }

        return response()->noContent();
    }

    /** Ends a maintenance in progress now (one still to come is removed). */
    public function endMaintenance(int $id): Response
    {
        $maintenance = StatusMaintenance::query()->findOrFail($id);
        if ($maintenance->isUpcoming()) {
            $maintenance->delete();
        } elseif ($maintenance->isActive()) {
            $maintenance->update(['ends_at' => now()]);
        }

        return response()->noContent();
    }

    public function destroyMaintenance(int $id): Response
    {
        StatusMaintenance::query()->where('id', $id)->delete();

        return response()->noContent();
    }
}
