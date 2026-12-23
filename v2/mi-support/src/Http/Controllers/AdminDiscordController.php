<?php

declare(strict_types=1);

namespace ModernIndigo\Support\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use ModernIndigo\Support\Models\DiscordLink;
use ModernIndigo\Support\Services\DiscordBot;
use ModernIndigo\Support\Services\SupportSettings;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Models\User;
use Throwable;

/** The page of the bot: where it stands, the addresses to give Discord, declaring its commands and a test message. */
class AdminDiscordController
{
    public function __construct(private readonly DiscordBot $bot, private readonly SupportSettings $settings) {}

    public function show(Request $request): JsonResponse
    {
        return new JsonResponse([
            'login' => $this->settings->loginEnabled(),
            'register' => $this->settings->registerEnabled(),
            'bot' => $this->bot->configured(),
            'redirect_url' => url('/auth/discord/callback'),
            'interactions_url' => url('/discord/interactions'),
            'invite_url' => $this->settings->botApplicationId() !== ''
                ? 'https://discord.com/oauth2/authorize?client_id='.rawurlencode($this->settings->botApplicationId()).'&scope=bot%20applications.commands&permissions=0'
                : null,
            'linked' => DiscordLink::query()->count(),
            'me' => DiscordLink::query()->whereKey($request->user()?->getAuthIdentifier())->value('discord_username'),
        ]);
    }

    public function registerCommands(): JsonResponse
    {
        if (! $this->bot->configured()) {
            throw new DisplayException(trans('ext-mi-support::messages.errors.bot_not_configured'));
        }

        try {
            return new JsonResponse(['count' => $this->bot->registerCommands()]);
        } catch (Throwable $exception) {
            throw new DisplayException($exception->getMessage());
        }
    }

    /** Sends a test card to the Discord account of the administrator who asks. */
    public function test(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $link = DiscordLink::query()->find($user->id);
        if (! $link instanceof DiscordLink) {
            throw new DisplayException(trans('ext-mi-support::messages.errors.not_linked'));
        }
        $sent = $this->bot->directMessage($link->discord_id, DiscordBot::card(
            (string) trans('ext-mi-support::messages.discord.test_title'),
            [(string) trans('ext-mi-support::messages.discord.test_body')],
            'success',
        ));
        if (! $sent) {
            throw new DisplayException(trans('ext-mi-support::messages.errors.dm_failed'));
        }

        return new JsonResponse(['sent' => true]);
    }
}
