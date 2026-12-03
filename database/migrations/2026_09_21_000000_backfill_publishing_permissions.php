<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The *-publishing permission set has been seeded since PermissionSeeder2 but
 * never granted to anything: every admin publishing route gates on the
 * *-releases set instead. Wiring the correct set (v2 admin publishing routes)
 * would therefore revoke publishing access from every existing role on deploy.
 *
 * Grant each publishing permission to any role that already holds its release
 * counterpart, so the rewiring is a no-op for people who already had access.
 */
return new class extends Migration
{
    private const MAP = [
        'view-releases' => 'view-publishing',
        'create-releases' => 'create-publishing',
        'edit-releases' => 'edit-publishing',
        'delete-releases' => 'delete-publishing',
        'manage-releases-status' => 'manage-publishing-status',
    ];

    public function up(): void
    {
        foreach (self::MAP as $from => $to) {
            $fromId = DB::table('access_permissions')->where('slug', $from)->value('id');
            $toId = DB::table('access_permissions')->where('slug', $to)->value('id');

            if (! $fromId || ! $toId) {
                continue;
            }

            $roleIds = DB::table('access_role_permissions')
                ->where('permission_id', $fromId)
                ->pluck('role_id');

            foreach ($roleIds as $roleId) {
                $exists = DB::table('access_role_permissions')
                    ->where('role_id', $roleId)
                    ->where('permission_id', $toId)
                    ->exists();

                if ($exists) {
                    continue;
                }

                DB::table('access_role_permissions')->insert([
                    'role_id' => $roleId,
                    'permission_id' => $toId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    /**
     * Removes ALL grants of the publishing permissions, not only the ones this
     * migration inserted — the pivot records no provenance, so they cannot be
     * told apart. A role granted view-publishing by hand would lose it on
     * rollback. Acceptable for a forward-only grant; stated so it is not a
     * surprise.
     */
    public function down(): void
    {
        $ids = DB::table('access_permissions')
            ->whereIn('slug', array_values(self::MAP))
            ->pluck('id');

        DB::table('access_role_permissions')->whereIn('permission_id', $ids)->delete();
    }
};
