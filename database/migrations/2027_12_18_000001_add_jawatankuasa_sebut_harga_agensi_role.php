<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private string $roleName = 'Jawatankuasa Sebut Harga Agensi';

    private string $permissionName = 'MeetingDecision:list';

    public function up(): void
    {
        $timestamp = now();
        $columns = Schema::getColumnListing('roles');
        $roleId = DB::table('roles')->where('name', $this->roleName)->value('id');

        if (! $roleId) {
            $role = ['name' => $this->roleName];

            if (in_array('display_name', $columns, true)) {
                $role['display_name'] = $this->roleName;
            }
            if (in_array('guard_name', $columns, true)) {
                $role['guard_name'] = 'web';
            }
            if (in_array('created_at', $columns, true)) {
                $role['created_at'] = $timestamp;
            }
            if (in_array('updated_at', $columns, true)) {
                $role['updated_at'] = $timestamp;
            }

            $roleId = DB::table('roles')->insertGetId($role);
        }

        $permissionId = DB::table('permissions')->where('name', $this->permissionName)->value('id');
        if (! $permissionId) {
            $permissionColumns = Schema::getColumnListing('permissions');
            $permission = [
                'name' => $this->permissionName,
                'group_name' => 'Tender',
                'display_name' => 'Keputusan Mesyuarat',
                'guard_name' => 'web',
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ];
            $permission = array_intersect_key($permission, array_flip($permissionColumns));
            $permissionId = DB::table('permissions')->insertGetId($permission);
        }

        if (Schema::hasTable('permission_role')) {
            $exists = DB::table('permission_role')
                ->where('role_id', $roleId)
                ->where('permission_id', $permissionId)
                ->exists();

            if (! $exists) {
                $row = ['role_id' => $roleId, 'permission_id' => $permissionId];
                if (Schema::hasColumn('permission_role', 'created_at')) {
                    $row['created_at'] = $timestamp;
                }
                if (Schema::hasColumn('permission_role', 'updated_at')) {
                    $row['updated_at'] = $timestamp;
                }
                DB::table('permission_role')->insert($row);
            }
        }

        if (Schema::hasTable('role_has_permissions')) {
            DB::table('role_has_permissions')->insertOrIgnore([
                'role_id' => $roleId,
                'permission_id' => $permissionId,
            ]);
        }

        if (class_exists(PermissionRegistrar::class)) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        $roleId = DB::table('roles')->where('name', $this->roleName)->value('id');
        if (! $roleId) {
            return;
        }

        if (Schema::hasTable('permission_role')) {
            DB::table('permission_role')->where('role_id', $roleId)->delete();
        }
        if (Schema::hasTable('role_has_permissions')) {
            DB::table('role_has_permissions')->where('role_id', $roleId)->delete();
        }
        if (Schema::hasTable('model_has_roles')) {
            DB::table('model_has_roles')->where('role_id', $roleId)->delete();
        }
        if (Schema::hasTable('role_user')) {
            DB::table('role_user')->where('role_id', $roleId)->delete();
        }

        DB::table('roles')->where('id', $roleId)->delete();

        if (class_exists(PermissionRegistrar::class)) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }
};
