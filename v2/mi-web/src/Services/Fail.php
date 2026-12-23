<?php

declare(strict_types=1);

namespace ModernIndigo\Web\Services;

use Pterodactyl\Exceptions\DisplayException;

/** The errors shown to people, in their language. */
final class Fail
{
    /** @param array<string, mixed> $replace */
    public static function text(string $key, array $replace = []): string
    {
        return (string) trans('ext-mi-web::messages.errors.'.$key, $replace);
    }

    /** @param array<string, mixed> $replace */
    public static function with(string $key, array $replace = []): DisplayException
    {
        return new DisplayException(self::text($key, $replace));
    }
}
