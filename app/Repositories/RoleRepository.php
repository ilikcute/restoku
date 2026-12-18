<?php

namespace App\Repositories;

use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleRepository
{
    public function getAll()
    {
        return Role::with('permissions')->get();
    }

    public function findById(int $id)
    {
        return Role::with('permissions')->findOrFail($id);
    }

    public function create(array $data)
    {
        return DB::transaction(function () use ($data) {
            $role = Role::create(['name' => $data['name'], 'guard_name' => 'web']);

            if (isset($data['permissions'])) {
                $role->syncPermissions($data['permissions']);
            }

            return $role;
        });
    }

    public function update(int $id, array $data)
    {
        return DB::transaction(function () use ($id, $data) {
            $role = Role::findOrFail($id);

            // shortcut: Spatie roles are global across tenants; protect system role identities and admin privileges
            if (in_array($role->name, ['admin', 'manager', 'cashier']) && isset($data['name']) && $data['name'] !== $role->name) {
                throw new \Exception('Cannot rename system roles.', 422);
            }

            if ($role->name === 'admin' && isset($data['permissions'])) {
                throw new \Exception('Cannot modify admin role permissions.', 422);
            }

            if (isset($data['name'])) {
                $role->name = $data['name'];
                $role->save();
            }

            if (isset($data['permissions'])) {
                $role->syncPermissions($data['permissions']);
            }

            // Clear permission cache
            app()->make(PermissionRegistrar::class)->forgetCachedPermissions();

            return $role;
        });
    }

    public function delete(int $id)
    {
        $role = Role::findOrFail($id);

        if (in_array($role->name, ['admin', 'manager', 'cashier'])) {
            throw new \Exception('Cannot delete system roles.', 422);
        }

        return $role->delete();
    }
}
