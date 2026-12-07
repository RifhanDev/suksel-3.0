<?php

namespace App\Support;

use App\User;

/**
 * LAPORAN access based on Admin role or assigned Report:* permissions.
 * Agency Admin also keeps a permission fallback list for pre-migrate roles.
 */
final class ReportAccess
{
    /**
     * Permissions granted to Agency Admin (and used as role fallback before migrate).
     */
    public const AGENCY_ADMIN_PERMISSIONS = [
        'Report:view',
        'Report:view:revenue_yearly',
        'Report:view:agency_transaction',
        'Report:view:agency_tender',
        'Report:view:agency_tender:organization_unit_id',
        'Report:view:agency_daily',
        'Report:view:agency_daily:organization_unit_id',
        'Report:view:gateway_daily',
        'Report:view:gateway_daily:organization_unit_id',
        'Report:view:vendor_status',
        'Report:view:vendor_code',
        'Report:view:vendor_district',
        'Report:view:user_agency',
        'Report:view:user_agency:organization_unit_id',
        'Report:view:user_activity',
        'Report:view:staff_activity',
    ];

    public static function canOpenMenu(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        if ($user->hasRole('Admin') || $user->hasRole('Agency Admin')) {
            return true;
        }

        if ($user->can('Report:view') || $user->can('Report:view:fpx_b2b_b2c')) {
            return true;
        }

        foreach (self::AGENCY_ADMIN_PERMISSIONS as $permission) {
            if ($permission === 'Report:view') {
                continue;
            }

            if ($user->can($permission)) {
                return true;
            }
        }

        return false;
    }

    public static function allows(?User $user, string ...$permissions): bool
    {
        if ($user === null || $permissions === []) {
            return false;
        }

        if ($user->hasRole('Admin')) {
            return true;
        }

        foreach ($permissions as $permission) {
            if ($user->can($permission)) {
                return true;
            }
        }

        // Agency Admin fallback before all permissions are migrated onto the role.
        if ($user->hasRole('Agency Admin')) {
            foreach ($permissions as $permission) {
                if (in_array($permission, self::AGENCY_ADMIN_PERMISSIONS, true)) {
                    return true;
                }
            }
        }

        return false;
    }
}
