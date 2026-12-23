<?php

declare(strict_types=1);

namespace ModernIndigo\Support\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use ModernIndigo\Support\Services\DiscordInteractions;
use ModernIndigo\Support\Services\SupportSettings;

/**
 * The address Discord sends the slash commands and the buttons of the bot to. Nothing is believed before the signature
 * of Discord is checked with the public key of the application.
 */
class DiscordInteractionController
{
    /** Discord sends at once: an older request is one sent again by someone else. */
    private const int MAX_AGE_SECONDS = 300;

    public function __invoke(Request $request, SupportSettings $settings, DiscordInteractions $interactions): JsonResponse|Response
    {
        $signature = (string) $request->header('X-Signature-Ed25519');
        $timestamp = (string) $request->header('X-Signature-Timestamp');
        $key = $settings->botPublicKey();

        if (
            preg_match('/^[0-9a-f]{128}$/i', $signature) !== 1
            || preg_match('/^\d{1,12}$/', $timestamp) !== 1
            || abs(time() - (int) $timestamp) > self::MAX_AGE_SECONDS
            || preg_match('/^[0-9a-f]{64}$/', $key) !== 1
            || ! sodium_crypto_sign_verify_detached((string) hex2bin($signature), $timestamp.$request->getContent(), (string) hex2bin($key))
        ) {
            return new Response('invalid request signature', 401);
        }

        $interaction = json_decode($request->getContent(), true);

        return new JsonResponse($interactions->handle(is_array($interaction) ? $interaction : []));
    }
}
