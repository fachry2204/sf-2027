<?php

namespace Tests\Feature\Admin;

use App\Models\Access\Permission;
use App\Models\Access\Role;
use App\Models\User\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleNotificationPreferencesTest extends TestCase
{
    use RefreshDatabase;

    private function adminUser(): User
    {
        $admin = User::factory()->create();

        $role = Role::create(['name' => 'Admin', 'description' => 'Admin']);
        foreach (['view-roles', 'manage-roles'] as $slug) {
            $permission = Permission::firstOrCreate(['slug' => $slug], ['name' => $slug]);
            $role->permissions()->attach($permission);
        }
        $admin->roles()->attach($role);

        return $admin;
    }

    public function test_store_persists_notification_preferences(): void
    {
        $permission = Permission::create(['name' => 'View Releases', 'slug' => 'view-releases']);

        $this->actingAs($this->adminUser())
            ->post(route('admin.user-roles.store'), [
                'name' => 'Operator',
                'description' => 'Operator',
                'permissions' => [$permission->id],
                'notifications' => ['aggregator', 'publishing'],
            ])
            ->assertRedirect(route('admin.user-roles.index'));

        $role = Role::where('name', 'Operator')->first();
        $this->assertNotNull($role);
        $this->assertEqualsCanonicalizing(
            ['aggregator', 'publishing'],
            $role->notificationPreferences->pluck('category')->all()
        );
    }

    public function test_store_rejects_unknown_category(): void
    {
        $permission = Permission::create(['name' => 'View Releases', 'slug' => 'view-releases']);

        $this->actingAs($this->adminUser())
            ->post(route('admin.user-roles.store'), [
                'name' => 'Operator',
                'description' => 'Operator',
                'permissions' => [$permission->id],
                'notifications' => ['bogus'],
            ])
            ->assertSessionHasErrors('notifications.0');
    }

    public function test_get_by_notification_category_resolves_roles(): void
    {
        $role = Role::create(['name' => 'Agg', 'description' => 'Agg']);
        $role->notificationPreferences()->create(['category' => 'aggregator']);

        $user = User::factory()->create();
        $user->roles()->attach($role);

        $this->assertTrue(User::getByNotificationCategory('aggregator')->contains('id', $user->id));
        $this->assertFalse(User::getByNotificationCategory('publishing')->contains('id', $user->id));
    }
}
