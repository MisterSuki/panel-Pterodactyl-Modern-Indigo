<?php

declare(strict_types=1);

namespace ModernIndigo\Account\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Pterodactyl\Contracts\Users\CompletesLogins;
use Pterodactyl\Contracts\Users\CreatesUsers;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Facades\Extensions;
use Pterodactyl\Models\User;

/**
 * Making an account from the login page, when the administration allows it. The new account is signed in right away.
 */
class RegisterController
{
    /** The address of 1.x: the login page opens on the form. */
    public function show(): RedirectResponse
    {
        return redirect('/auth/login?register=1');
    }

    /** @throws DisplayException */
    public function store(Request $request, CreatesUsers $users, CompletesLogins $logins): JsonResponse
    {
        if (! (bool) Extensions::settings('mi-account')->get('registration', false)) {
            throw new DisplayException('Registration is currently disabled on this Panel.');
        }
        abort_if($request->user() instanceof User, 409, 'You are already signed in.');

        $request->merge([
            'username' => mb_strtolower(trim((string) $request->input('username'))),
            'email' => mb_strtolower(trim((string) $request->input('email'))),
        ]);
        $data = $request->validate([
            'username' => ['required', 'string', 'between:3,191', 'regex:/^[a-z0-9]([\w\.-]+)[a-z0-9]$/', 'unique:users,username'],
            'email' => ['required', 'email:strict', 'between:1,191', 'unique:users,email'],
            'name_first' => ['required', 'string', 'between:1,191'],
            'name_last' => ['required', 'string', 'between:1,191'],
            'password' => ['required', 'string', 'min:8', 'max:191', 'confirmed'],
        ]);

        // Logged in the activity of the panel by the panel itself, with the welcome email.
        $user = $users->create([
            'username' => $data['username'],
            'email' => $data['email'],
            'name_first' => $data['name_first'],
            'name_last' => $data['name_last'],
            'password' => $data['password'],
            'root_admin' => false,
        ]);

        return new JsonResponse(['data' => $logins->establish($user)->toResponseData()]);
    }
}
