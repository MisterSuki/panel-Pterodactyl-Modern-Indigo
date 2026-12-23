<?php

declare(strict_types=1);

namespace ModernIndigo\Support\Services;

use ModernIndigo\Support\Models\DiscordLink;
use ModernIndigo\Support\Models\Ticket;
use Pterodactyl\Models\User;

/** Tells a person on Discord that the staff answered their ticket, when they linked Discord and the bot is set up. */
class DiscordNotifier
{
    public function __construct(private readonly DiscordBot $bot, private readonly SupportSettings $settings) {}

    public function ticketAnswered(Ticket $ticket, User $staff): bool
    {
        if (! $this->settings->notifyTickets() || ! $this->bot->configured()) {
            return false;
        }
        $link = DiscordLink::query()->find($ticket->user_id);
        if (! $link instanceof DiscordLink) {
            return false;
        }
        $owner = User::query()->find($ticket->user_id);
        $locale = $owner?->language ?: (string) config('app.locale', 'en');
        $url = mb_rtrim((string) config('app.url'), '/').'/account/support/'.$ticket->id;
        $open = DiscordBot::link((string) trans('ext-mi-support::messages.discord.open_ticket', [], $locale), $url);

        return $this->bot->directMessage($link->discord_id, DiscordBot::card(
            (string) trans('ext-mi-support::messages.discord.answered_title', ['id' => $ticket->id], $locale),
            [(string) trans('ext-mi-support::messages.discord.answered_body', ['subject' => $ticket->subject, 'name' => $staff->username], $locale)],
            'info',
            array_values(array_filter([$open])),
        ));
    }
}
