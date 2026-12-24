<?php

declare(strict_types=1);

namespace ModernIndigo\Support\Services;

use ModernIndigo\Support\StaffAccess;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use ModernIndigo\Support\Models\Ticket;
use ModernIndigo\Support\Models\TicketMessage;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Models\User;
use Throwable;

/**
 * The life of a support ticket: opening it, answering, closing and reopening it, and what each person may see. On the
 * panel 2.0 the staff are the root administrators, who are the only ones to reach the admin pages of an extension.
 */
class TicketService
{
    public const int MAX_OPEN_TICKETS = 5;

    public const int MAX_BODY = 5000;

    public function __construct(private readonly DiscordNotifier $notifier) {}

    /** @throws DisplayException */
    public function open(User $user, string $subject, string $category, ?int $serverId, string $body, string $priority = 'normal'): Ticket
    {
        $open = Ticket::query()->where('user_id', $user->id)->where('status', '!=', Ticket::CLOSED)->count();
        if ($open >= self::MAX_OPEN_TICKETS && ! $user->root_admin) {
            throw new DisplayException(trans('ext-mi-support::messages.errors.too_many', ['max' => self::MAX_OPEN_TICKETS]));
        }
        if ($serverId !== null && ! $this->canReferenceServer($user, $serverId)) {
            throw new DisplayException(trans('ext-mi-support::messages.errors.server'));
        }

        return DB::transaction(function () use ($user, $subject, $category, $serverId, $body, $priority): Ticket {
            $ticket = Ticket::query()->create([
                'user_id' => $user->id,
                'server_id' => $serverId,
                'subject' => mb_trim($subject),
                'category' => in_array($category, Ticket::CATEGORIES, true) ? $category : 'general',
                'priority' => in_array($priority, Ticket::PRIORITIES, true) ? $priority : 'normal',
                'status' => Ticket::OPEN,
                'last_message_at' => now(),
            ]);
            $message = $this->write($ticket, $user, $body, false, false);
            // The person wrote it: they have seen it.
            $ticket->update(['user_read_id' => $message->id]);

            return $ticket;
        });
    }

    /**
     * A staff answer makes the ticket "answered" (and gives it to them if nobody had it); an answer of the person makes
     * it "open" again. An internal note changes nothing about the ticket.
     *
     * @throws DisplayException
     */
    public function reply(Ticket $ticket, User $author, string $body, bool $asStaff, bool $internal = false): TicketMessage
    {
        if ($ticket->isClosed()) {
            throw new DisplayException(trans('ext-mi-support::messages.errors.closed'));
        }
        if ($internal && ! $asStaff) {
            throw new DisplayException(trans('ext-mi-support::messages.errors.internal'));
        }

        $message = DB::transaction(function () use ($ticket, $author, $body, $asStaff, $internal): TicketMessage {
            $message = $this->write($ticket, $author, $body, $asStaff, $internal);
            if ($internal) {
                $ticket->touch();

                return $message;
            }
            $changes = ['status' => $asStaff ? Ticket::ANSWERED : Ticket::OPEN, 'last_message_at' => now()];
            if ($asStaff && $ticket->assigned_to === null) {
                $changes['assigned_to'] = $author->id;
            }
            if (! $asStaff) {
                $changes['user_read_id'] = $message->id;
            }
            $ticket->update($changes);

            return $message;
        });

        if ($asStaff && ! $internal && $ticket->user_id !== $author->id) {
            try {
                $this->notifier->ticketAnswered($ticket, $author);
            } catch (Throwable) {
                // The answer is written; a message that cannot be sent does not stop it.
            }
            $this->ring($ticket);
        }

        return $message;
    }

    public function close(Ticket $ticket, User $by): Ticket
    {
        if (! $ticket->isClosed()) {
            $ticket->update(['status' => Ticket::CLOSED, 'closed_at' => now(), 'closed_by' => $by->id]);
        }

        return $ticket;
    }

    /** A closed ticket goes back to waiting for the staff. */
    public function reopen(Ticket $ticket): Ticket
    {
        if ($ticket->isClosed()) {
            $ticket->update(['status' => Ticket::OPEN, 'closed_at' => null, 'closed_by' => null]);
        }

        return $ticket;
    }

    /**
     * What the staff can change: the priority, who takes care of it, and the status.
     *
     * @param  array{priority?: string, assigned_to?: int|null, status?: string}  $data
     *
     * @throws DisplayException
     */
    public function update(Ticket $ticket, User $by, array $data): Ticket
    {
        $changes = [];
        if (isset($data['priority'])) {
            if (! in_array($data['priority'], Ticket::PRIORITIES, true)) {
                throw new DisplayException(trans('ext-mi-support::messages.errors.priority'));
            }
            $changes['priority'] = $data['priority'];
        }
        if (array_key_exists('assigned_to', $data)) {
            if ($data['assigned_to'] !== null && ! in_array((int) $data['assigned_to'], StaffAccess::userIdsWith('tickets.manage'), true)) {
                throw new DisplayException(trans('ext-mi-support::messages.errors.assignee'));
            }
            $changes['assigned_to'] = $data['assigned_to'];
        }
        if (isset($data['status'])) {
            if (! in_array($data['status'], Ticket::STATUSES, true)) {
                throw new DisplayException(trans('ext-mi-support::messages.errors.status'));
            }
            $changes += $data['status'] === Ticket::CLOSED
                ? ['status' => Ticket::CLOSED, 'closed_at' => $ticket->closed_at ?? now(), 'closed_by' => $ticket->closed_by ?? $by->id]
                : ['status' => $data['status'], 'closed_at' => null, 'closed_by' => null];
        }
        if ($changes !== []) {
            $ticket->update($changes);
        }

        return $ticket;
    }

    /**
     * The messages after the given one, oldest first. The person who opened the ticket does not get the internal notes.
     *
     * @return Collection<int, TicketMessage>
     */
    public function messagesAfter(Ticket $ticket, int $after, bool $asStaff): Collection
    {
        return $ticket->messages()
            ->with('author:id,username,avatar')
            ->where('id', '>', $after)
            ->when(! $asStaff, fn ($query) => $query->where('is_internal', false))
            ->get();
    }

    public function markRead(Ticket $ticket, int $upTo): void
    {
        if ($upTo > $ticket->user_read_id) {
            $ticket->forceFill(['user_read_id' => $upTo])->saveQuietly();
        }
    }

    /** How many tickets have an answer from the staff that the person has not read yet. */
    public function unreadCount(User $user): int
    {
        return Ticket::query()->where('user_id', $user->id)->whereExists(function ($query): void {
            $query->select(DB::raw(1))->from('ticket_messages')
                ->whereColumn('ticket_messages.ticket_id', 'tickets.id')
                ->where('ticket_messages.is_staff', true)
                ->where('ticket_messages.is_internal', false)
                ->whereColumn('ticket_messages.id', '>', 'tickets.user_read_id');
        })->count();
    }

    /** @return array<string, mixed> */
    public function presentMessage(TicketMessage $message, int $viewerId): array
    {
        return [
            'id' => $message->id,
            'body' => $message->body,
            'staff' => $message->is_staff,
            'internal' => $message->is_internal,
            'author' => $message->author->username ?? '?',
            'avatar' => $message->author?->avatar_url,
            'mine' => $message->user_id === $viewerId,
            'at' => $message->created_at->toAtomString(),
        ];
    }

    /** @return array<string, mixed> */
    public function presentTicket(Ticket $ticket, bool $unread = false): array
    {
        return [
            'id' => $ticket->id,
            'subject' => $ticket->subject,
            'category' => $ticket->category,
            'priority' => $ticket->priority,
            'status' => $ticket->status,
            'server' => $ticket->server_id ? ['id' => $ticket->server_id, 'name' => $ticket->server?->name, 'identifier' => $ticket->server?->uuidShort] : null,
            'unread' => $unread,
            'created_at' => $ticket->created_at->toAtomString(),
            'last_message_at' => ($ticket->last_message_at ?? $ticket->created_at)->toAtomString(),
            'closed_at' => $ticket->closed_at?->toAtomString(),
        ];
    }

    /** A person can only link a ticket to a server they can open, or any for an administrator. */
    private function canReferenceServer(User $user, int $serverId): bool
    {
        return $user->root_admin || $user->accessibleServers()->where('servers.id', $serverId)->exists();
    }

    /** @throws DisplayException */
    private function write(Ticket $ticket, User $author, string $body, bool $staff, bool $internal): TicketMessage
    {
        $body = mb_trim(str_replace(["\r\n", "\r"], "\n", $body));
        if ($body === '') {
            throw new DisplayException(trans('ext-mi-support::messages.errors.empty'));
        }
        if (mb_strlen($body) > self::MAX_BODY) {
            throw new DisplayException(trans('ext-mi-support::messages.errors.too_long', ['max' => self::MAX_BODY]));
        }

        return TicketMessage::query()->create([
            'ticket_id' => $ticket->id,
            'user_id' => $author->id,
            'body' => $body,
            'is_staff' => $staff,
            'is_internal' => $internal,
        ]);
    }

    /** In the bell of the person (extension mi-notify), as on 1.x: the staff answered their ticket. */
    private function ring(Ticket $ticket): void
    {
        $notifier = 'ModernIndigo\\Notify\\Services\\Notifier';
        $owner = User::query()->where('id', $ticket->user_id)->first();
        if (! class_exists($notifier) || ! $owner instanceof User) {
            return;
        }
        try {
            app($notifier)->textToUser($owner, 'ticket_reply', ['id' => $ticket->id, 'subject' => $ticket->subject], 'info', '/account/support/'.$ticket->id);
        } catch (Throwable) {
            // The answer is written; the bell is only a reminder.
        }
    }
}
