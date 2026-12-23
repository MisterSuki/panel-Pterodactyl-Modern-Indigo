<?php

declare(strict_types=1);

namespace ModernIndigo\Lang\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Pterodactyl\Models\User;

/**
 * The language of the person signed in. Pterodactyl 2 only lets an administrator change it; on 1.x everyone chose
 * their own on their account page, and so they do again.
 */
class LanguageController
{
    /** The languages offered: those the extension has a dictionary for. */
    public const array LANGUAGES = ['en', 'fr'];

    public function update(Request $request): Response
    {
        $data = $request->validate(['language' => ['required', 'string', Rule::in(self::LANGUAGES)]]);

        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $user->forceFill(['language' => $data['language']])->save();

        return response()->noContent();
    }
}
