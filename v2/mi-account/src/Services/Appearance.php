<?php

declare(strict_types=1);

namespace ModernIndigo\Account\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Pterodactyl\Facades\Extensions;
use Pterodactyl\Models\User;
use Throwable;

/**
 * The look each person chooses for themselves, as on Modern Indigo 1.x: an accent colour and a background that replace
 * the ones of the site ("default" keeps them), and the animations they can turn off. Kept in the settings of the
 * extension for that user; what someone had chosen on 1.x (the users.appearance column) is taken the first time.
 */
class Appearance
{
    public const array ACCENTS = ['blue', 'indigo', 'purple', 'pink', 'red', 'orange', 'green', 'teal', 'graphite'];

    public const array MODES = ['gradient', 'animated', 'image'];

    public const array GRADIENTS = ['liquid', 'midnight', 'ocean', 'sunset', 'forest'];

    public const array EFFECTS = ['aurora', 'silk', 'plasma', 'waves', 'lines', 'glow', 'beams', 'stars', 'bubbles'];

    public const array DEFAULTS = ['accent' => 'default', 'mode' => 'default', 'gradient' => 'liquid', 'effect' => 'aurora', 'motion' => true];

    private const string KEY = 'appearance';

    /** @return array{accent: string, mode: string, gradient: string, effect: string, motion: bool} */
    public function of(User $user): array
    {
        $saved = Extensions::settings('mi-account')->forUser($user)->get(self::KEY);

        return $this->clean(is_array($saved) ? $saved : ($this->fromVersionOne($user) ?? []));
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array{accent: string, mode: string, gradient: string, effect: string, motion: bool}
     */
    public function save(User $user, array $values): array
    {
        $clean = $this->clean(array_merge($this->of($user), $values));
        Extensions::settings('mi-account')->forUser($user)->set(self::KEY, $clean);

        return $clean;
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array{accent: string, mode: string, gradient: string, effect: string, motion: bool}
     */
    public function clean(array $raw): array
    {
        $value = array_merge(self::DEFAULTS, array_intersect_key($raw, self::DEFAULTS));

        return [
            'accent' => in_array($value['accent'], self::ACCENTS, true) ? $value['accent'] : 'default',
            'mode' => in_array($value['mode'], self::MODES, true) ? $value['mode'] : 'default',
            'gradient' => in_array($value['gradient'], self::GRADIENTS, true) ? $value['gradient'] : 'liquid',
            'effect' => in_array($value['effect'], self::EFFECTS, true) ? $value['effect'] : 'aurora',
            'motion' => filter_var($value['motion'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true,
        ];
    }

    /** @return array<string, mixed>|null */
    private function fromVersionOne(User $user): ?array
    {
        try {
            if (! Schema::hasColumn('users', 'appearance')) {
                return null;
            }
            $raw = json_decode((string) DB::table('users')->where('id', $user->id)->value('appearance'), true);
        } catch (Throwable) {
            return null;
        }

        return is_array($raw) ? $raw : null;
    }
}
