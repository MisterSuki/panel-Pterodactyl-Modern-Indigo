<?php

declare(strict_types=1);

namespace ModernIndigo\Support;

use Pterodactyl\Models\User;
use Throwable;

/**
 * Who of the staff can work on the tickets. The roles are kept by mi-account; without it only the root administrators
 * can, as before.
 */
final class StaffAccess
{
    private const string SERVICE = 'ModernIndigo\\Account\\Services\\Staff';

    public static function can(?User $user, string $permission): bool
    {
        if (! $user instanceof User) {
            return false;
        }
        if ($user->root_admin) {
            return true;
        }
        try {
            return class_exists(self::SERVICE) && (bool) app(self::SERVICE)->can($user, $permission);
        } catch (Throwable) {
            return false;
        }
    }

    /** @return list<int> */
    public static function userIdsWith(string $permission): array
    {
        try {
            if (class_exists(self::SERVICE)) {
                return array_map('intval', (array) app(self::SERVICE)->userIdsWith($permission));
            }
        } catch (Throwable) {
        }

        return User::query()->where('root_admin', true)->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }
}
