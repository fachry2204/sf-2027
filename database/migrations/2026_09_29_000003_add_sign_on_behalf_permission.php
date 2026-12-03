<?php

use App\Models\Access\Permission;
use App\Models\Access\Role;
use Illuminate\Database\Migrations\Migration;

/**
 * Signing for a songwriter is a heavier act than approving a request: it puts a
 * name on an agreement the person did not personally accept. It gets its own
 * permission rather than riding on manage-publishing-status, so it can be
 * withheld from roles that otherwise run the review queue.
 *
 * Granted on install to whoever already holds manage-publishing-status, so the
 * deploy does not silently remove a capability staff were using through the
 * guest link.
 */
return new class extends Migration
{
    private array $permission = [
        'name' => 'Sign Publishing On Behalf',
        'slug' => 'sign-publishing-on-behalf',
        'description' => 'Record a songwriter signature on their behalf, attributed to the acting staff member',
        'category' => 'publishing',
    ];

    public function up(): void
    {
        $permission = Permission::firstOrCreate(
            ['slug' => $this->permission['slug']],
            $this->permission + ['created_at' => now(), 'updated_at' => now()],
        );

        $roles = Role::whereHas(
            'permissions',
            fn ($q) => $q->where('slug', 'manage-publishing-status'),
        )->get();

        foreach ($roles as $role) {
            // syncWithoutDetaching is idempotent — safe to re-run.
            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }
    }

    public function down(): void
    {
        $permission = Permission::where('slug', $this->permission['slug'])->first();

        $permission?->roles()->detach();
        $permission?->delete();
    }
};
