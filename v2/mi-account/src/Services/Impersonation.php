<?php

declare(strict_types=1);

namespace ModernIndigo\Account\Services;

use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\User;

/**
 * A root administrator opens the account of a user to see what they see, then comes back to their own account. The
 * administrator is kept in the session; another root administrator can never be opened.
 */
class Impersonation
{
    /** The id of the administrator, kept in the session while they use the account of someone else. */
    public const string SESSION = 'mi_account_impersonator';

    /** @throws DisplayException */
    public function start(Request $request, User $admin, User $user): void
    {
        if (! $admin->root_admin) {
            throw new DisplayException('Only a root administrator can open the account of a user.');
        }
        if ($user->id === $admin->id) {
            throw new DisplayException('This is your own account.');
        }
        if ($user->root_admin) {
            throw new DisplayException('The account of another root administrator cannot be opened.');
        }

        Activity::event('admin:user.impersonate')->subject($user)->property(['username' => $user->username])->log();
        // A session that is already somebody else's keeps the first administrator (no chain of accounts).
        $original = $request->session()->get(self::SESSION) ?? $admin->id;
        $this->switchTo($request, $user);
        $request->session()->put(self::SESSION, $original);
    }

    /** The administrator behind the current session, when it is someone else's account. */
    public function admin(Request $request): ?User
    {
        $id = $request->hasSession() ? $request->session()->get(self::SESSION) : null;
        $admin = is_int($id) || ctype_digit((string) $id) ? User::query()->where('id', (int) $id)->first() : null;

        return $admin instanceof User && $admin->root_admin ? $admin : null;
    }

    /**
     * Back to the account of the administrator. Returns where to go: the page of the user they were looking at, or
     * the login page when the administrator is gone (the session simply ends).
     */
    public function stop(Request $request): string
    {
        $admin = $this->admin($request);
        $request->session()->forget(self::SESSION);
        $current = $request->user();

        if (! $admin instanceof User) {
            $guard = Auth::guard('web');
            if ($guard instanceof StatefulGuard) {
                $guard->logout();
            }
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return '/auth/login';
        }

        $this->switchTo($request, $admin);
        if ($current instanceof User) {
            Activity::event('admin:user.impersonate-stop')->subject($current)->property(['username' => $current->username])->log();

            return '/panel/users/'.$current->id;
        }

        return '/panel';
    }

    /**
     * Signs the session in as another account (a new session id), with the password print of that account: the check
     * of the sessions (auth.session) compares it on every page and would sign out a session that kept the old one.
     */
    private function switchTo(Request $request, User $user): void
    {
        $guard = Auth::guard('web');
        if (! $guard instanceof StatefulGuard) {
            throw new DisplayException('The panel has no session to sign in with.');
        }
        $request->session()->migrate(true);
        $guard->login($user);
        Auth::shouldUse('web');
        $request->setUserResolver(fn () => $user);
        if ($guard instanceof SessionGuard) {
            $request->session()->put('password_hash_web', $guard->hashPasswordForCookie((string) $user->getAuthPassword()));
        }
    }
}
