<?php

declare(strict_types=1);

namespace ModernIndigo\Account\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use ModernIndigo\Account\Services\Staff;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Models\User;

/** Admin > Staff: the roles and who has one. "me" tells anyone signed in what their role lets them do. */
class StaffController
{
    public function __construct(private readonly Staff $staff) {}

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $role = $user->root_admin ? null : DB::table('mi_staff_members')->join('mi_staff_roles', 'mi_staff_roles.id', '=', 'mi_staff_members.role_id')
            ->where('mi_staff_members.user_id', $user->id)->value('mi_staff_roles.name');

        return new JsonResponse(['root' => (bool) $user->root_admin, 'role' => $role, 'permissions' => $this->staff->permissions($user)]);
    }

    public function index(): JsonResponse
    {
        $roles = DB::table('mi_staff_roles')->orderBy('name')->get();
        $counts = DB::table('mi_staff_members')->select('role_id', DB::raw('count(*) as total'))->groupBy('role_id')->pluck('total', 'role_id');
        $members = DB::table('mi_staff_members')->join('users', 'users.id', '=', 'mi_staff_members.user_id')
            ->orderBy('users.username')->get(['users.id', 'users.username', 'users.email', 'mi_staff_members.role_id']);

        return new JsonResponse([
            'catalog' => Staff::CATALOG,
            'roles' => $roles->map(fn (object $role): array => [
                'id' => (int) $role->id,
                'name' => (string) $role->name,
                'description' => $role->description,
                'permissions' => Staff::normalize((array) json_decode((string) $role->permissions, true)),
                'members' => (int) ($counts[$role->id] ?? 0),
            ])->all(),
            'members' => $members->map(fn (object $member): array => ['id' => (int) $member->id, 'username' => (string) $member->username, 'email' => (string) $member->email, 'role_id' => (int) $member->role_id])->all(),
        ]);
    }

    public function saveRole(Request $request, ?int $role = null): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:64', Rule::unique('mi_staff_roles', 'name')->ignore($role)],
            'description' => ['nullable', 'string', 'max:191'],
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', Rule::in(Staff::all())],
        ]);
        $values = ['name' => $data['name'], 'description' => $data['description'] ?? null, 'permissions' => json_encode(Staff::normalize($data['permissions'])), 'updated_at' => now()];
        if ($role === null) {
            $role = DB::table('mi_staff_roles')->insertGetId($values + ['created_at' => now()]);
        } else {
            abort_unless(DB::table('mi_staff_roles')->where('id', $role)->update($values) > 0 || DB::table('mi_staff_roles')->where('id', $role)->exists(), 404);
        }

        return new JsonResponse(['id' => $role], 201);
    }

    public function deleteRole(int $role): Response
    {
        DB::table('mi_staff_roles')->where('id', $role)->delete();

        return new Response('', 204);
    }

    public function addMember(Request $request): JsonResponse
    {
        $data = $request->validate([
            'user' => ['required', 'string', 'max:191'],
            'role_id' => ['required', 'integer', 'exists:mi_staff_roles,id'],
        ]);
        $user = User::query()->where('username', $data['user'])->orWhere('email', $data['user'])->first();
        if (! $user instanceof User) {
            throw new DisplayException('Nobody has this username or email address.');
        }
        if ($user->root_admin) {
            throw new DisplayException('A root administrator can already do everything.');
        }
        DB::table('mi_staff_members')->updateOrInsert(['user_id' => $user->id], ['role_id' => $data['role_id'], 'updated_at' => now(), 'created_at' => now()]);

        return new JsonResponse(['id' => $user->id], 201);
    }

    public function removeMember(int $user): Response
    {
        DB::table('mi_staff_members')->where('user_id', $user)->delete();

        return new Response('', 204);
    }
}
