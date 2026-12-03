<?php

namespace Tests\Feature\V2;

use App\Models\Access\Permission;
use App\Models\Access\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The admin publishing area (v1 and v2) gates on the *-publishing permission
 * set, which was seeded but never granted. Without the backfill, deploying that
 * change locks every existing admin out of publishing.
 */
class PermissionBackfillTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'database/migrations/2026_09_21_000000_backfill_publishing_permissions.php';

    private function permissionId(string $slug): int
    {
        return (int) Permission::firstOrCreate(
            ['slug' => $slug],
            ['name' => $slug, 'description' => '', 'category' => 'test'],
        )->id;
    }

    private function runBackfill(): void
    {
        $migration = require base_path(self::MIGRATION);
        $migration->up();
    }

    public function test_a_role_holding_a_release_permission_gains_its_publishing_counterpart(): void
    {
        $role = Role::create(['name' => 'Ops', 'description' => 'test']);
        $role->permissions()->attach($this->permissionId('edit-releases'));

        $this->assertFalse($role->permissions()->where('slug', 'edit-publishing')->exists());

        $this->permissionId('edit-publishing');
        $this->runBackfill();

        $this->assertTrue($role->fresh()->permissions()->where('slug', 'edit-publishing')->exists());
    }

    public function test_every_mapped_pair_is_granted(): void
    {
        $map = [
            'view-releases' => 'view-publishing',
            'create-releases' => 'create-publishing',
            'edit-releases' => 'edit-publishing',
            'delete-releases' => 'delete-publishing',
            'manage-releases-status' => 'manage-publishing-status',
        ];

        $role = Role::create(['name' => 'Full', 'description' => 'test']);
        foreach ($map as $from => $to) {
            $role->permissions()->attach($this->permissionId($from));
            $this->permissionId($to);
        }

        $this->runBackfill();

        foreach ($map as $to) {
            $this->assertTrue(
                $role->fresh()->permissions()->where('slug', $to)->exists(),
                "missing {$to}",
            );
        }
    }

    public function test_a_role_holding_nothing_gains_nothing(): void
    {
        $role = Role::create(['name' => 'Empty', 'description' => 'test']);
        foreach (['view-releases', 'view-publishing'] as $slug) {
            $this->permissionId($slug);
        }

        $this->runBackfill();

        $this->assertSame(0, $role->fresh()->permissions()->count());
    }

    public function test_running_twice_does_not_duplicate_grants(): void
    {
        $role = Role::create(['name' => 'Twice', 'description' => 'test']);
        $role->permissions()->attach($this->permissionId('view-releases'));
        $toId = $this->permissionId('view-publishing');

        $this->runBackfill();
        $this->runBackfill();

        $count = DB::table('access_role_permissions')
            ->where('role_id', $role->id)
            ->where('permission_id', $toId)
            ->count();

        $this->assertSame(1, $count);
    }
}
