<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class AdmissionsPermissionSeeder extends Seeder
{
    public function run(): void
    {
        $guard = config('auth.defaults.guard', 'web');
        $permissions = [
            'admissions.view', 'admissions.create', 'admissions.review', 'admissions.enroll',
            'admissions.capacity.manage', 'admissions.capacity.override', 'admissions.submit',
        ];
        $records = collect($permissions)->mapWithKeys(fn (string $name) => [$name => Permission::firstOrCreate(['name' => $name, 'guard_name' => $guard])]);
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        $reviewers = ['admissions.view', 'admissions.create', 'admissions.review', 'admissions.enroll', 'admissions.capacity.manage'];
        foreach (['school-admin', 'headmaster'] as $roleName) {
            $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => $guard]);
            $role->givePermissionTo(collect($reviewers)->map(fn ($name) => $records[$name])->all());
            $role->givePermissionTo($records['admissions.capacity.override']);
        }

        $deputy = Role::firstOrCreate(['name' => 'deputy-headmaster', 'guard_name' => $guard]);
        $deputy->givePermissionTo(collect($reviewers)->map(fn ($name) => $records[$name])->all());

        $superAdmin = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => $guard]);
        $superAdmin->givePermissionTo(collect($permissions)->filter(fn ($name) => $name !== 'admissions.submit')->map(fn ($name) => $records[$name])->all());

        $integration = Role::firstOrCreate(['name' => 'admissions-integration', 'guard_name' => $guard]);
        $integration->givePermissionTo($records['admissions.submit']);

        $registrar->forgetCachedPermissions();
    }
}
