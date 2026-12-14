<?php

namespace Tests\Feature;

use App\Models\Access\Permission;
use App\Models\Access\Role;
use App\Models\User\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AutomationDeleteTest extends TestCase
{
    use DatabaseTransactions;

    public function test_a_deleted_batch_takes_its_jobs_with_it(): void
    {
        $user = User::create(['name' => 'Staf', 'email' => uniqid().'@example.test', 'password' => 'x']);
        $user->forceFill(['email_verified_at' => now()])->save();
        $role = Role::create(['name' => 'R'.uniqid(), 'description' => 'x']);
        $role->permissions()->attach(Permission::firstOrCreate(['slug' => 'manage-automation'], ['name' => 'a', 'description' => 'x', 'category' => 'system'])->id);
        $user->roles()->attach($role);

        DB::table('job_batches')->insert(['id' => 'batch-uji', 'name' => 'Broadcast ID 14', 'total_jobs' => 1, 'pending_jobs' => 1, 'failed_jobs' => 0, 'failed_job_ids' => '[]', 'created_at' => time()]);
        $job = fn (string $payload) => DB::table('jobs')->insertGetId(['queue' => 'default', 'payload' => $payload, 'attempts' => 0, 'available_at' => time(), 'created_at' => time()]);
        $job('{"batchId":"batch-uji"}');
        $other = $job('{"batchId":"lain"}');

        $this->actingAs($user)->delete('/admin/automation/batch/batch-uji')->assertRedirect('/admin/automation');
        $this->assertSame([$other], DB::table('jobs')->pluck('id')->all());
        $this->assertDatabaseMissing('job_batches', ['id' => 'batch-uji']);
        $this->actingAs($user)->delete('/admin/automation/job/'.$other)->assertRedirect('/admin/automation');
        $this->actingAs($user)->delete('/admin/automation/failed/999999')->assertNotFound();
    }
}
