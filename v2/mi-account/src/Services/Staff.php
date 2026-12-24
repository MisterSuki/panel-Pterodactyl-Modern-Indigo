<?php

declare(strict_types=1);

namespace ModernIndigo\Account\Services;

use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\User;
use Throwable;

/**
 * The staff roles of Modern Indigo. A root administrator can do everything; someone with a role can do what the role
 * gives, in the parts of the theme the staff works in. The other extensions ask here (when mi-account is installed).
 */
class Staff
{
    /** Each section and what a role can be given in it ("manage" also gives "view"). */
    public const array CATALOG = [
        'tickets' => ['view' => 'Read the support tickets.', 'manage' => 'Answer, assign and close the support tickets, and write internal notes.'],
        'shop' => ['view' => 'See the offers, the orders and the credit of the people.', 'manage' => 'Create and change offers, handle the orders and correct the credit of a person.'],
    ];

    /** @var array<int, list<string>> */
    private array $cache = [];

    /** @return list<string> */
    public static function all(): array
    {
        $all = [];
        foreach (self::CATALOG as $section => $abilities) {
            foreach (array_keys($abilities) as $ability) {
                $all[] = $section.'.'.$ability;
            }
        }

        return $all;
    }

    /**
     * @param  array<int, mixed>  $requested
     * @return list<string>
     */
    public static function normalize(array $requested): array
    {
        $valid = array_values(array_intersect(self::all(), array_map('strval', $requested)));
        foreach ($valid as $permission) {
            if (str_ends_with($permission, '.manage')) {
                $valid[] = str_replace('.manage', '.view', $permission);
            }
        }
        $valid = array_values(array_unique($valid));
        sort($valid);

        return $valid;
    }

    /** @return list<string> */
    public function permissions(User $user): array
    {
        if ($user->root_admin) {
            return self::all();
        }

        return $this->cache[(int) $user->id] ??= $this->load((int) $user->id);
    }

    public function can(User $user, string $permission): bool
    {
        return in_array($permission, $this->permissions($user), true);
    }

    /**
     * The people who have a permission: the root administrators and the staff whose role gives it.
     *
     * @return list<int>
     */
    public function userIdsWith(string $permission): array
    {
        $ids = User::query()->where('root_admin', true)->pluck('id')->map(fn ($id): int => (int) $id)->all();
        try {
            foreach (DB::table('mi_staff_members')->join('mi_staff_roles', 'mi_staff_roles.id', '=', 'mi_staff_members.role_id')->get(['mi_staff_members.user_id', 'mi_staff_roles.permissions']) as $row) {
                $permissions = json_decode((string) $row->permissions, true);
                if (is_array($permissions) && in_array($permission, $permissions, true)) {
                    $ids[] = (int) $row->user_id;
                }
            }
        } catch (Throwable) {
        }

        return array_values(array_unique($ids));
    }

    public function forget(): void
    {
        $this->cache = [];
    }

    /** @return list<string> */
    private function load(int $user): array
    {
        try {
            $raw = DB::table('mi_staff_members')->join('mi_staff_roles', 'mi_staff_roles.id', '=', 'mi_staff_members.role_id')
                ->where('mi_staff_members.user_id', $user)->value('mi_staff_roles.permissions');
        } catch (Throwable) {
            return [];
        }
        $permissions = json_decode((string) $raw, true);

        return is_array($permissions) ? self::normalize($permissions) : [];
    }
}
