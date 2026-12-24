<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The staff roles. On Pterodactyl 2.0 the admin area is for the root administrators alone, so a role opens the parts of
 * the theme that the staff works in (the support tickets, the shop) from their own "Staff" page. The roles of Modern
 * Indigo 1.x (admin_roles and users.admin_role_id) are taken once, with the permissions that still mean something.
 * Self-contained: it runs before the classes of the extension are loaded.
 */
return new class extends Migration
{
    private const array PERMISSIONS = ['tickets.view', 'tickets.manage', 'shop.view', 'shop.manage'];

    public function up(): void
    {
        if (! Schema::hasTable('mi_staff_roles')) {
            Schema::create('mi_staff_roles', function (Blueprint $table) {
                $table->increments('id');
                $table->string('name', 64)->unique();
                $table->string('description', 191)->nullable();
                $table->text('permissions');
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('mi_staff_members')) {
            Schema::create('mi_staff_members', function (Blueprint $table) {
                $table->unsignedInteger('user_id')->primary();
                $table->unsignedInteger('role_id');
                $table->timestamps();
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->foreign('role_id')->references('id')->on('mi_staff_roles')->cascadeOnDelete();
            });
        }

        $this->importVersionOne();
    }

    private function importVersionOne(): void
    {
        if (! Schema::hasTable('admin_roles') || DB::table('mi_staff_roles')->exists()) {
            return;
        }

        $now = now();
        $ids = [];
        foreach (DB::table('admin_roles')->orderBy('id')->get() as $role) {
            $permissions = json_decode((string) $role->permissions, true);
            $kept = array_values(array_intersect(self::PERMISSIONS, is_array($permissions) ? $permissions : []));
            foreach ($kept as $permission) {
                if (str_ends_with($permission, '.manage')) {
                    $kept[] = str_replace('.manage', '.view', $permission);
                }
            }
            $kept = array_values(array_unique($kept));
            sort($kept);
            $ids[(int) $role->id] = DB::table('mi_staff_roles')->insertGetId([
                'name' => mb_substr((string) $role->name, 0, 64),
                'description' => $role->description,
                'permissions' => json_encode($kept),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        if ($ids === [] || ! Schema::hasColumn('users', 'admin_role_id')) {
            return;
        }
        foreach (DB::table('users')->whereNotNull('admin_role_id')->where('root_admin', false)->get(['id', 'admin_role_id']) as $user) {
            if (isset($ids[(int) $user->admin_role_id])) {
                DB::table('mi_staff_members')->insertOrIgnore(['user_id' => $user->id, 'role_id' => $ids[(int) $user->admin_role_id], 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mi_staff_members');
        Schema::dropIfExists('mi_staff_roles');
    }
};
