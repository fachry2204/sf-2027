<?php

namespace Tests\Feature;

use App\Models\Access\Permission;
use App\Models\Access\Role;
use App\Models\User\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LayoutTest extends TestCase
{
    use RefreshDatabase;

    private function user(array $profile = []): User
    {
        $user = User::create(['name' => 'Uji Layout', 'email' => uniqid() . '@example.test', 'password' => 'secret-pass']);
        $user->forceFill(['email_verified_at' => now()])->save();
        if ($profile) {
            $user->profile()->create(['firstname' => 'UJI', 'phone' => '', 'address1' => 'x', 'zip' => '1', 'country' => 'ID', 'bankname' => 'x', 'bankbranch' => 'x', 'accountname' => 'x', 'accountnumber' => '1'] + $profile);
        }

        return $user->fresh();
    }

    public function test_customer_gets_the_customer_menu_and_keeps_a_visible_logout(): void
    {
        $this->actingAs($this->user(['status' => 'verified', 'is_company' => 1]))->get('/profile')->assertOk()
            ->assertSeeInOrder(['topbar-profile', 'topbar-logout'], false)
            ->assertSee('topbar-who', false)
            ->assertSee('My Contracts')->assertSee('My Transactions')
            ->assertDontSee('Administrative Tools')->assertDontSee('class="sf-search"', false);
    }

    public function test_admin_menu_still_follows_permissions(): void
    {
        $admin = $this->user(['status' => 'verified', 'is_company' => 0]);
        $role = Role::create(['name' => 'Peninjau', 'description' => 'Test']);
        $role->permissions()->attach(Permission::firstOrCreate(['slug' => 'view-users'], ['name' => 'view-users', 'description' => '', 'category' => 'test'])->id);
        $admin->roles()->attach($role);

        $this->actingAs($admin)->get('/profile')->assertOk()
            ->assertSee('Administrative Tools')->assertSee('User Management')->assertSee('Peninjau')
            ->assertDontSee('Broadcast Message')->assertDontSee('All Releases')
            ->assertSee('css/sf-layout.css', false);
    }
}
