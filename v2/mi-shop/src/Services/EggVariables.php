<?php

declare(strict_types=1);

namespace ModernIndigo\Shop\Services;

use Illuminate\Validation\ValidationException;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\EggVariable;

/**
 * The variables of an egg that nobody can fill in when the shop makes a server: the ones the egg requires and gives no
 * default value for (a FiveM licence...). An offer has to set them, a custom server asks the client for them.
 */
class EggVariables
{
    /** @return list<array{env: string, name: string, description: string}> */
    public static function required(Egg $egg): array
    {
        $egg->loadMissing('variables');

        return $egg->variables
            ->filter(fn (EggVariable $variable): bool => self::isRequired($variable))
            ->map(fn (EggVariable $variable): array => [
                'env' => (string) $variable->env_variable,
                'name' => (string) ($variable->name ?: $variable->env_variable),
                'description' => (string) $variable->description,
            ])->values()->all();
    }

    /**
     * For every egg, the names of the variables an offer has to set.
     *
     * @return array<int, list<string>>
     */
    public static function requiredByEgg(): array
    {
        $eggs = [];
        foreach (Egg::query()->with('variables')->get() as $egg) {
            $names = array_column(self::required($egg), 'env');
            if ($names !== []) {
                $eggs[$egg->id] = $names;
            }
        }

        return $eggs;
    }

    /**
     * The variables an offer sets for an egg, written "NAME=value" one per line. They have to be variables of the egg,
     * and every variable the egg requires without a default value has to be given.
     *
     * @return array<string, string>
     *
     * @throws ValidationException
     */
    public static function parse(string $text, Egg $egg): array
    {
        $egg->loadMissing('variables');
        $known = $egg->variables->keyBy('env_variable');
        $given = [];
        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $line) {
            $line = mb_trim($line);
            if ($line === '') {
                continue;
            }
            [$name, $value] = array_pad(explode('=', $line, 2), 2, '');
            $name = mb_trim($name);
            if (! $known->has($name)) {
                throw ValidationException::withMessages(['environment' => trans('ext-mi-shop::messages.errors.unknown_variable', ['name' => $name])]);
            }
            $given[$name] = mb_trim($value);
        }
        foreach ($egg->variables as $variable) {
            if (self::isRequired($variable) && ($given[$variable->env_variable] ?? '') === '') {
                throw ValidationException::withMessages(['environment' => trans('ext-mi-shop::messages.errors.missing_variable', ['name' => $variable->env_variable])]);
            }
        }

        return $given;
    }

    private static function isRequired(EggVariable $variable): bool
    {
        $rules = is_array($variable->rules) ? implode('|', $variable->rules) : (string) $variable->rules;

        return str_contains($rules, 'required') && ! str_contains($rules, 'nullable') && (string) $variable->default_value === '';
    }
}
