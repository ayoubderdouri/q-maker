<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RolesAndPermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_users_have_uuids_and_can_be_assigned_roles_and_permissions(): void
    {
        $user = User::factory()->create();
        $role = Role::create(['name' => 'editor']);
        $permission = Permission::create(['name' => 'surveys.edit']);

        $user->assignRole($role);
        $user->givePermissionTo($permission);

        $this->assertTrue(Str::isUuid($user->id));
        $this->assertTrue($user->hasRole('editor'));
        $this->assertTrue($user->can('surveys.edit'));
        $this->assertDatabaseHas('model_has_roles', [
            'role_id' => $role->id,
            'model_type' => User::class,
            'model_uuid' => $user->id,
        ]);
        $this->assertDatabaseHas('model_has_permissions', [
            'permission_id' => $permission->id,
            'model_type' => User::class,
            'model_uuid' => $user->id,
        ]);
    }
}
