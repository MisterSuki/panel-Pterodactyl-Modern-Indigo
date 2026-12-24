<?php

declare(strict_types=1);

namespace ModernIndigo\Account\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use ModernIndigo\Account\Services\Appearance;
use Pterodactyl\Models\User;

/** The look the person who is signed in chose for themselves. */
class AppearanceController
{
    public function __construct(private readonly Appearance $appearance) {}

    public function show(Request $request): JsonResponse
    {
        return new JsonResponse(['appearance' => $this->appearance->of($this->user($request))]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'accent' => ['sometimes', 'string', Rule::in(['default', ...Appearance::ACCENTS])],
            'mode' => ['sometimes', 'string', Rule::in(['default', ...Appearance::MODES])],
            'gradient' => ['sometimes', 'string', Rule::in(Appearance::GRADIENTS)],
            'effect' => ['sometimes', 'string', Rule::in(Appearance::EFFECTS)],
            'motion' => ['sometimes', 'boolean'],
        ]);

        return new JsonResponse(['appearance' => $this->appearance->save($this->user($request), $data)]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
