<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $requiredPermissions = [
            'procurement.view',
            'procurement.approve',
            'procurement.requisitions.create',
            'procurement.purchase-orders.create',
            'procurement.purchase-orders.issue',
        ];

        foreach ($requiredPermissions as $permName) {
            Permission::findOrCreate($permName, 'web');
        }

        // Ensure Procurement Officer can create & submit requisitions (and create/issue POs after approval)
        if ($officer = Role::where('name', 'procurement-officer')->where('guard_name', 'web')->first()) {
            $officer->givePermissionTo([
                'procurement.view',
                'procurement.requisitions.create',
                'procurement.purchase-orders.create',
                'procurement.purchase-orders.issue',
            ]);
        }

        // Ensure all leadership superiors can view & authorize submitted requisitions
        foreach (['super-admin', 'school-admin', 'headmaster', 'deputy-headmaster', 'bursar'] as $approverRole) {
            if ($role = Role::where('name', $approverRole)->where('guard_name', 'web')->first()) {
                $role->givePermissionTo(['procurement.view', 'procurement.approve']);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Permission sync is intentionally non-destructive on rollback.
    }
};
