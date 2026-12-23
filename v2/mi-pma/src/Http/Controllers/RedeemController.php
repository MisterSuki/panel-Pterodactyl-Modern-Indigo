<?php

declare(strict_types=1);

namespace ModernIndigo\Pma\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use ModernIndigo\Pma\Services\PmaConfig;
use ModernIndigo\Pma\Services\SignOn;

/**
 * POST /api/phpmyadmin/redeem, the address of 1.x: called by the sign-in script of phpMyAdmin, never by a browser. It
 * gives the credentials of a database in exchange for a single-use token, and only to a caller that knows the shared
 * secret. Every kind of failure gets the same answer, so it says nothing about what was wrong.
 */
class RedeemController
{
    public function __construct(private readonly PmaConfig $config, private readonly SignOn $signOn) {}

    public function __invoke(Request $request): JsonResponse
    {
        $secret = $this->config->secret();
        $given = (string) $request->header('X-Signon-Secret', '');
        $token = $request->json('token');

        $credentials = null;
        if ($secret !== null && hash_equals($secret, $given) && is_string($token)) {
            $credentials = $this->signOn->redeem($token);
        }

        if ($credentials === null) {
            return new JsonResponse(['error' => 'Not found.'], 404, ['Cache-Control' => 'no-store']);
        }

        return new JsonResponse($credentials, 200, ['Cache-Control' => 'no-store']);
    }
}
