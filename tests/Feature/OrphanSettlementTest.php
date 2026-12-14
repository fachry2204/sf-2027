<?php

namespace Tests\Feature;

use App\Models\Access\Permission;
use App\Models\Access\Role;
use App\Models\Settlement\Settlement;
use App\Models\User\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrphanSettlementTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_settlement_without_owner_does_not_break_the_list_or_export(): void
    {
        $admin = User::create(['name' => 'Admin', 'email' => uniqid().'@example.test', 'password' => 'secret-pass']);
        $admin->forceFill(['email_verified_at' => now()])->save();
        $role = Role::create(['name' => 'R'.uniqid(), 'description' => 'Test']);
        foreach (['admin', 'view-releases', 'view-transactions'] as $slug) {
            $role->permissions()->attach(Permission::firstOrCreate(['slug' => $slug], ['name' => $slug, 'description' => '', 'category' => 'test'])->id);
        }
        $admin->roles()->attach($role);
        // left behind when an account was removed: the migration sets profileid to null
        $s = new Settlement(['profileid' => null, 'type' => 'aggregator', 'quarter' => 2, 'year' => 2026, 'gross' => 0, 'aggregator' => 0,
            'subtotal' => 0, 'tax' => 0, 'tax2' => 0, 'total' => 0, 'taxrate' => 0, 'taxrate2' => 0, 'status' => 'carried_over', 'skip_carryover_check' => true]);
        $s->recipient_id = 0;
        $s->recipient_type = \App\Models\User\Profile::class;
        $s->save();

        $this->actingAs($admin)->getJson('/admin/releases/transaction/_ajax/data?year=2026')->assertOk()->assertJsonPath('results.0.profile_name', '-');
        $this->assertStringContainsString('2026', $this->actingAs($admin)->post('/admin/releases/transaction/export', ['year' => '2026'])->assertOk()->streamedContent());
    }
}
