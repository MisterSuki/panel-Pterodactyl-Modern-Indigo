<?php

declare(strict_types=1);

namespace ModernIndigo\Support\Http\Controllers;

use ModernIndigo\Support\StaffAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use ModernIndigo\Support\Models\Ticket;
use ModernIndigo\Support\Models\TicketMessage;
use ModernIndigo\Support\Services\TicketService;
use ModernIndigo\Support\Services\TicketTranscript;
use Pterodactyl\Models\User;

/**
 * Every ticket, for the staff (the root administrators, who alone reach the admin API of an extension): read and
 * answer them, write internal notes, and change their priority, who takes care of them and their status.
 */
class AdminTicketController
{
    public function __construct(private readonly TicketService $tickets, private readonly TicketTranscript $transcript) {}

    public function index(Request $request): JsonResponse
    {
        $status = (string) $request->query('status', 'active');
        $search = mb_trim((string) $request->query('q', ''));
        $page = Ticket::query()->with(['user:id,username', 'assignee:id,username', 'server:id,name,uuidShort'])
            ->when($status === 'active', fn ($query) => $query->where('status', '!=', Ticket::CLOSED))
            ->when(in_array($status, Ticket::STATUSES, true), fn ($query) => $query->where('status', $status))
            ->when($status === 'mine', fn ($query) => $query->where('assigned_to', $request->user()?->getAuthIdentifier())->where('status', '!=', Ticket::CLOSED))
            ->when(in_array((string) $request->query('priority'), Ticket::PRIORITIES, true), fn ($query) => $query->where('priority', (string) $request->query('priority')))
            ->when($search !== '', function ($query) use ($search): void {
                $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $search).'%';
                $query->where(fn ($inner) => $inner->where('subject', 'like', $term)
                    ->orWhereIn('user_id', User::query()->where('username', 'like', $term)->orWhere('email', 'like', $term)->select('id'))
                    ->orWhere('id', ctype_digit($search) ? (int) $search : 0));
            })
            ->orderByRaw("case status when 'open' then 0 when 'answered' then 1 else 2 end")
            ->orderByRaw("case priority when 'urgent' then 0 when 'high' then 1 when 'normal' then 2 else 3 end")
            ->orderByDesc('last_message_at')
            ->paginate(30);

        return new JsonResponse([
            'tickets' => collect($page->items())->map(fn (Ticket $ticket): array => $this->summary($ticket))->all(),
            'counts' => Ticket::query()->select('status', DB::raw('count(*) as total'))->groupBy('status')->pluck('total', 'status'),
            'page' => $page->currentPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
        ]);
    }

    public function show(Request $request, int $ticket): JsonResponse
    {
        $model = Ticket::query()->with(['user:id,username,email', 'assignee:id,username', 'server:id,name,uuidShort'])->findOrFail($ticket);
        $viewer = (int) $request->user()?->getAuthIdentifier();

        return new JsonResponse([
            'ticket' => $this->summary($model) + ['email' => $model->user?->email],
            'messages' => $this->tickets->messagesAfter($model, 0, true)->map(fn (TicketMessage $message): array => $this->tickets->presentMessage($message, $viewer))->all(),
            'staff' => User::query()->whereIn('id', StaffAccess::userIdsWith('tickets.manage'))->orderBy('username')->get(['id', 'username'])
                ->map(fn (User $user): array => ['id' => $user->id, 'username' => $user->username])->all(),
        ]);
    }

    public function messages(Request $request, int $ticket): JsonResponse
    {
        $model = Ticket::query()->findOrFail($ticket);
        $viewer = (int) $request->user()?->getAuthIdentifier();

        return new JsonResponse([
            'status' => $model->status,
            'messages' => $this->tickets->messagesAfter($model, max(0, $request->integer('after')), true)
                ->map(fn (TicketMessage $message): array => $this->tickets->presentMessage($message, $viewer))->all(),
        ]);
    }

    public function reply(Request $request, int $ticket): JsonResponse
    {
        $model = Ticket::query()->findOrFail($ticket);
        $data = $request->validate(['message' => ['required', 'string', 'max:'.TicketService::MAX_BODY], 'internal' => ['sometimes', 'boolean']]);
        $staff = $request->user();
        abort_unless($staff instanceof User, 401);
        $internal = (bool) ($data['internal'] ?? false);
        // An answer in a closed ticket opens it again: the staff may always add something. A note does not.
        if (! $internal) {
            $this->tickets->reopen($model);
        }
        $message = $this->tickets->reply($model, $staff, $data['message'], true, $internal);

        return new JsonResponse($this->tickets->presentMessage($message->load('author:id,username,avatar'), $staff->id), 201);
    }

    public function update(Request $request, int $ticket): JsonResponse
    {
        $model = Ticket::query()->findOrFail($ticket);
        $data = $request->validate([
            'priority' => ['sometimes', 'string', Rule::in(Ticket::PRIORITIES)],
            'assigned_to' => ['sometimes', 'nullable', 'integer'],
            'status' => ['sometimes', 'string', Rule::in(Ticket::STATUSES)],
        ]);
        $staff = $request->user();
        abort_unless($staff instanceof User, 401);
        $this->tickets->update($model, $staff, $data);

        return new JsonResponse($this->summary($model->refresh()->load(['user:id,username', 'assignee:id,username', 'server:id,name,uuidShort'])));
    }

    public function transcript(Request $request, int $ticket): Response
    {
        $model = Ticket::query()->findOrFail($ticket);
        $html = $request->query('format') === 'html';
        $locale = (string) ($request->user()?->getAttribute('language') ?: config('app.locale'));

        return new Response($html ? $this->transcript->html($model, true, $locale) : $this->transcript->text($model, true, $locale), 200, [
            'Content-Type' => $html ? 'text/html; charset=utf-8' : 'text/plain; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$this->transcript->filename($model, $html ? 'html' : 'txt').'"',
        ]);
    }

    /** @return array<string, mixed> */
    private function summary(Ticket $ticket): array
    {
        return $this->tickets->presentTicket($ticket) + [
            'user' => $ticket->user ? ['id' => $ticket->user->id, 'username' => $ticket->user->username] : null,
            'assignee' => $ticket->assignee ? ['id' => $ticket->assignee->id, 'username' => $ticket->assignee->username] : null,
        ];
    }
}
