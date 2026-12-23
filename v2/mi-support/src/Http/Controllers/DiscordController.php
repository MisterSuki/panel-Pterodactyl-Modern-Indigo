<?php

declare(strict_types=1);

namespace ModernIndigo\Support\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use ModernIndigo\Support\Models\DiscordLink;
use ModernIndigo\Support\Services\SupportSettings;
use Pterodactyl\Contracts\Users\CompletesLogins;
use Pterodactyl\Contracts\Users\CreatesUsers;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\User;
use RuntimeException;
use Throwable;

/**
 * Signing in, signing up and linking an account with Discord (OAuth2). Signing in goes through the panel's own login:
 * an account with two-factor authentication still has to give its code, so Discord never goes around it. The result of
 * every attempt reaches the page as a `discord` code from a fixed list, never as free text.
 */
class DiscordController
{
    private const string AUTHORIZE_URL = 'https://discord.com/oauth2/authorize';

    private const string TOKEN_URL = 'https://discord.com/api/oauth2/token';

    private const string PROFILE_URL = 'https://discord.com/api/users/@me';

    public function __construct(private readonly SupportSettings $settings) {}

    /** Sends the visitor to Discord. Someone already signed in links their account instead. */
    public function redirect(Request $request): RedirectResponse
    {
        $intent = $request->user() !== null ? 'link' : 'login';
        if (! $this->settings->loginEnabled()) {
            return $this->failed($intent, 'disabled');
        }

        $state = Str::random(40);
        $request->session()->put('mi_discord_oauth', ['state' => $state, 'intent' => $intent]);

        return redirect()->away(self::AUTHORIZE_URL.'?'.http_build_query([
            'client_id' => $this->settings->clientId(),
            'redirect_uri' => $this->callbackUrl(),
            'response_type' => 'code',
            'scope' => 'identify email',
            'state' => $state,
        ]));
    }

    public function callback(Request $request, CompletesLogins $logins, CreatesUsers $users): RedirectResponse
    {
        $stored = $request->session()->pull('mi_discord_oauth');
        $user = $request->user();
        $intent = is_array($stored) && ($stored['intent'] ?? '') === 'link' && $user instanceof User ? 'link' : 'login';

        if (! $this->settings->loginEnabled()) {
            return $this->failed($intent, 'disabled');
        }
        if ($request->filled('error')) {
            return $this->failed($intent, 'cancelled');
        }
        $state = (string) $request->query('state', '');
        if (! is_array($stored) || empty($stored['state']) || ! hash_equals((string) $stored['state'], $state) || ! $request->filled('code')) {
            return $this->failed($intent, 'failed');
        }

        try {
            $profile = $this->fetchProfile((string) $request->query('code'));
        } catch (Throwable $exception) {
            Log::warning('The Discord sign in could not be completed.', ['error' => $exception->getMessage()]);

            return $this->failed($intent, 'failed');
        }

        return $intent === 'link' && $user instanceof User ? $this->link($user, $profile) : $this->login($profile, $logins, $users);
    }

    /** The Discord account linked to the person who is signed in. */
    public function status(Request $request): JsonResponse
    {
        $link = DiscordLink::query()->find($request->user()?->getAuthIdentifier());

        return new JsonResponse([
            'available' => $this->settings->loginEnabled(),
            'linked' => $link instanceof DiscordLink,
            'username' => $link?->discord_username,
        ]);
    }

    public function unlink(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        if (DiscordLink::query()->whereKey($user->id)->delete() > 0) {
            Activity::event('user:account.discord-unlinked')->subject($user)->log();
        }

        return new JsonResponse(['linked' => false]);
    }

    /** @param array<string, mixed> $profile */
    private function link(User $user, array $profile): RedirectResponse
    {
        $discordId = (string) $profile['id'];
        $owner = DiscordLink::query()->where('discord_id', $discordId)->value('user_id');
        if ($owner !== null && (int) $owner !== $user->id) {
            return $this->failed('link', 'taken');
        }

        $this->store($user, $profile);
        Activity::event('user:account.discord-linked')->subject($user)->property(['discord' => $profile['username'] ?? null])->log();

        return redirect('/account?discord=linked');
    }

    /** @param array<string, mixed> $profile */
    private function login(array $profile, CompletesLogins $logins, CreatesUsers $users): RedirectResponse
    {
        $discordId = (string) $profile['id'];
        // The email address is only trusted when Discord says its owner verified it.
        $email = ! empty($profile['verified']) && ! empty($profile['email']) ? mb_strtolower((string) $profile['email']) : null;

        $userId = DiscordLink::query()->where('discord_id', $discordId)->value('user_id');
        $user = $userId === null ? null : User::query()->find($userId);

        if (! $user instanceof User && $email !== null && ($existing = User::query()->where('email', $email)->first()) instanceof User) {
            // An administrator links Discord from their account page while signed in: a matching email address alone
            // never opens an account that reaches the admin area.
            if ($existing->root_admin) {
                return $this->failed('login', 'admin_link');
            }
            if (DiscordLink::query()->whereKey($existing->id)->exists()) {
                return $this->failed('login', 'other_discord');
            }
            $this->store($existing, $profile);
            $user = $existing;
        }

        if (! $user instanceof User) {
            if (! $this->settings->registerEnabled()) {
                return $this->failed('login', 'no_account');
            }
            if ($email === null) {
                return $this->failed('login', 'no_email');
            }

            try {
                $user = $users->create([
                    'email' => $email,
                    'username' => $this->uniqueUsername((string) ($profile['username'] ?? '')),
                    'name_first' => Str::limit((string) ($profile['global_name'] ?? $profile['username'] ?? 'Discord'), 191, ''),
                    'name_last' => 'Discord',
                ]);
            } catch (Throwable $exception) {
                Log::warning('An account could not be made from Discord.', ['error' => $exception->getMessage()]);

                return $this->failed('login', 'failed');
            }
            $this->store($user, $profile);
        }

        $result = $logins->complete($user);
        if (! $result->complete) {
            // The two-factor code is asked on the panel's own page, which takes the token from the login page.
            return redirect('/auth/login?'.http_build_query(['discord' => 'checkpoint', 'token' => $result->confirmationToken]));
        }

        return redirect($result->intended ?: '/');
    }

    /** @param array<string, mixed> $profile */
    private function store(User $user, array $profile): void
    {
        DiscordLink::query()->updateOrCreate(['user_id' => $user->id], [
            'discord_id' => (string) $profile['id'],
            'discord_username' => Str::limit((string) ($profile['username'] ?? ''), 191, ''),
        ]);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws RuntimeException
     */
    private function fetchProfile(string $code): array
    {
        $token = Http::asForm()->acceptJson()->timeout(10)->post(self::TOKEN_URL, [
            'client_id' => $this->settings->clientId(),
            'client_secret' => $this->settings->clientSecret(),
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $this->callbackUrl(),
        ])->throw()->json('access_token');
        if (! is_string($token) || $token === '') {
            throw new RuntimeException('Discord did not give an access token.');
        }

        $profile = Http::withToken($token)->acceptJson()->timeout(10)->get(self::PROFILE_URL)->throw()->json();
        if (! is_array($profile) || empty($profile['id']) || preg_match('/^\d{5,25}$/', (string) $profile['id']) !== 1) {
            throw new RuntimeException('Discord did not give a profile.');
        }

        return $profile;
    }

    /** A Discord handle made into a username that is valid and free. */
    private function uniqueUsername(string $handle): string
    {
        $base = mb_trim((string) preg_replace('/[^a-z0-9_.-]/', '', mb_strtolower($handle)), '_.-');
        $base = mb_substr($base, 0, 32);
        if (mb_strlen($base) < 3) {
            $base = 'user'.$base;
        }
        $candidate = $base;
        for ($attempt = 0; User::query()->where('username', $candidate)->exists(); $attempt++) {
            $candidate = $attempt < 20 ? $base.random_int(100, 99999) : 'user'.Str::lower(Str::random(12));
        }

        return $candidate;
    }

    private function callbackUrl(): string
    {
        return url('/auth/discord/callback');
    }

    private function failed(string $intent, string $code): RedirectResponse
    {
        return redirect(($intent === 'link' ? '/account' : '/auth/login').'?discord='.$code);
    }
}
