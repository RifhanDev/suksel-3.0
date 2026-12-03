<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const PERMISSION = 'Report:view:fpx_b2b_b2c';

    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $row = [
            'group_name' => 'Report',
            'display_name' => 'Lihat dan jana laporan transaksi FPX B2B/B2C',
            'created_at' => now(),
            'updated_at' => now(),
        ];

        if (Schema::hasColumn('permissions', 'guard_name')) {
            $row['guard_name'] = 'web';
        }

        DB::table('permissions')->updateOrInsert(['name' => self::PERMISSION], $row);

        if (class_exists(PermissionRegistrar::class)) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $permissionId = DB::table('permissions')->where('name', self::PERMISSION)->value('id');
        if (! $permissionId) {
            return;
        }

        foreach (['permission_role', 'role_has_permissions', 'model_has_permissions'] as $table) {
            if (Schema::hasTable($table)) {
                DB::table($table)->where('permission_id', $permissionId)->delete();
            }
        }

        DB::table('permissions')->where('id', $permissionId)->delete();

        if (class_exists(PermissionRegistrar::class)) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }
};
