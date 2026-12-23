<?php

declare(strict_types=1);

namespace ModernIndigo\Support\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use ModernIndigo\Support\Models\Ticket;
use ModernIndigo\Support\Models\TicketMessage;
use ModernIndigo\Support\Services\TicketService;
use ModernIndigo\Support\Services\TicketTranscript;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * The tickets of the person who is signed in. They never see anyone else's: another person's ticket does not exist for
 * them. The conversation is followed by asking for the messages after the last one seen.
 */
class ClientTicketController
{
    public function __construct(private readonly TicketService $tickets, private readonly TicketTranscript $transcript) {}

    public function index(Request $request): JsonResponse
    {
        $tickets = Ticket::query()->where('user_id', $this->user($request)->id)
            ->with('server:id,name,uuidShort')
            ->withExists(['messages as unread' => fn ($query) => $query
                ->where('is_staff', true)->where('is_internal', false)
                ->whereColumn('ticket_messages.id', '>', 'tickets.user_read_id')])
            ->orderByRaw("case when status = 'closed' then 1 else 0 end")
            ->orderByDesc('last_message_at')
            ->limit(100)->get();

        return new JsonResponse([
            'tickets' => $tickets->map(fn (Ticket $ticket): array => $this->tickets->presentTicket($ticket, (bool) $ticket->getAttribute('unread')))->all(),
            'servers' => $this->user($request)->accessibleServers()->orderBy('servers.name')->limit(200)->get(['servers.id', 'servers.name'])
                ->map(fn (Server $server): array => ['id' => $server->id, 'name' => $server->name])->all(),
            'max_body' => TicketService::MAX_BODY,
        ]);
    }

    /** How many tickets have an answer that has not been read: the badge of the "Support" link. */
    public function unread(Request $request): JsonResponse
    {
        return new JsonResponse(['count' => $this->tickets->unreadCount($this->user($request))]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'min:3', 'max:120'],
            'category' => ['required', 'string', Rule::in(Ticket::CATEGORIES)],
            'priority' => ['nullable', 'string', Rule::in(['low', 'normal', 'high'])],
            'server_id' => ['nullable', 'integer'],
            'message' => ['required', 'string', 'max:'.TicketService::MAX_BODY],
        ]);
        $ticket = $this->tickets->open(
            $this->user($request),
            $data['subject'],
            $data['category'],
            isset($data['server_id']) ? (int) $data['server_id'] : null,
            $data['message'],
            $data['priority'] ?? 'normal',
        );

        return new JsonResponse($this->tickets->presentTicket($ticket), 201);
    }

    /** The ticket with its whole conversation, which counts as read. */
    public function show(Request $request, int $ticket): JsonResponse
    {
        $model = $this->find($request, $ticket);
        $messages = $this->tickets->messagesAfter($model, 0, false);
        $this->tickets->markRead($model, (int) ($messages->last()->id ?? 0));

        return new JsonResponse([
            'ticket' => $this->tickets->presentTicket($model->load('server:id,name,uuidShort')),
            'messages' => $messages->map(fn (TicketMessage $message): array => $this->tickets->presentMessage($message, $this->user($request)->id))->all(),
        ]);
    }

    /** What is new since the message the page has seen, and the state of the ticket. */
    public function messages(Request $request, int $ticket): JsonResponse
    {
        $model = $this->find($request, $ticket);
        $messages = $this->tickets->messagesAfter($model, max(0, $request->integer('after')), false);
        if ($messages->isNotEmpty()) {
            $this->tickets->markRead($model, (int) $messages->last()->id);
        }

        return new JsonResponse([
            'status' => $model->status,
            'messages' => $messages->map(fn (TicketMessage $message): array => $this->tickets->presentMessage($message, $this->user($request)->id))->all(),
        ]);
    }

    public function reply(Request $request, int $ticket): JsonResponse
    {
        $model = $this->find($request, $ticket);
        $data = $request->validate(['message' => ['required', 'string', 'max:'.TicketService::MAX_BODY]]);
        $message = $this->tickets->reply($model, $this->user($request), $data['message'], false);

        return new JsonResponse($this->tickets->presentMessage($message->load('author:id,username,avatar'), $this->user($request)->id), 201);
    }

    public function close(Request $request, int $ticket): JsonResponse
    {
        return new JsonResponse($this->tickets->presentTicket($this->tickets->close($this->find($request, $ticket), $this->user($request))));
    }

    public function reopen(Request $request, int $ticket): JsonResponse
    {
        return new JsonResponse($this->tickets->presentTicket($this->tickets->reopen($this->find($request, $ticket))));
    }

    /** The transcript, as a text file or as a page that prints (?format=html). */
    public function transcript(Request $request, int $ticket): Response
    {
        $model = $this->find($request, $ticket);
        $locale = $this->user($request)->language ?: (string) config('app.locale');
        $html = $request->query('format') === 'html';

        return new Response($html ? $this->transcript->html($model, false, $locale) : $this->transcript->text($model, false, $locale), 200, [
            'Content-Type' => $html ? 'text/html; charset=utf-8' : 'text/plain; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$this->transcript->filename($model, $html ? 'html' : 'txt').'"',
        ]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }

    private function find(Request $request, int $id): Ticket
    {
        return Ticket::query()->where('user_id', $this->user($request)->id)->findOrFail($id);
    }
}
