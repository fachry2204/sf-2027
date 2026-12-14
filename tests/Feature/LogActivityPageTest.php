<?php

namespace Tests\Feature;

use App\Models\Access\Permission;
use App\Models\Access\Role;
use App\Models\User\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LogActivityPageTest extends TestCase
{
    use DatabaseTransactions;

    private function staff(array $slugs): User
    {
        $user = User::create(['name' => 'Staf', 'email' => uniqid().'@example.test', 'password' => 'x']);
        $user->forceFill(['email_verified_at' => now()])->save();
        $role = Role::create(['name' => 'R'.uniqid(), 'description' => 'x']);
        $role->permissions()->sync(array_map(fn ($slug) => Permission::firstOrCreate(['slug' => $slug], ['name' => $slug, 'description' => 'x', 'category' => 'system'])->id, $slugs));
        $user->roles()->attach($role);

        return $user;
    }

    public function test_rows_are_explained_and_only_the_permission_can_empty_the_log(): void
    {
        DB::table('logs')->insert(['level' => 'error', 'message' => 'SQLSTATE[HY000] broken', 'created_at' => now(), 'updated_at' => now()]);
        $viewer = $this->staff(['view-logging']);
        $admin = $this->staff(['view-logging', 'delete-logs']);

        $this->actingAs($viewer)->get('/admin/logactivity')->assertOk()->assertDontSee('lg-clear"', false);
        $plain = $this->actingAs($viewer)->getJson('/admin/logactivity/search?attention=1&length=50')->assertOk()->json('data.0.plain');
        $this->assertNotSame('SQLSTATE[HY000] broken', $plain);
        $this->actingAs($viewer)->delete('/admin/logactivity')->assertForbidden();

        $this->actingAs($admin)->get('/admin/logactivity')->assertSee('lg-clear"', false);
        $this->actingAs($admin)->delete('/admin/logactivity')->assertRedirect('/admin/logactivity');
        $this->assertSame(1, DB::table('logs')->count()); // only the note saying who emptied it
        $this->assertSame($admin->id, (int) DB::table('logs')->value('userid'));
    }
}
