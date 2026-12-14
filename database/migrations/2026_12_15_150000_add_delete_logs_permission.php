<?php

use App\Models\Access\Permission;
use App\Models\Access\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Additive: emptying the system log is its own permission, given to the Super Admin roles only. */
return new class extends Migration
{
    public function up(): void
    {
        $permission = Permission::firstOrCreate(['slug' => 'delete-logs'], [
            'name' => 'Delete system logs',
            'description' => 'Empty the whole system log',
            'category' => 'system',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Role::where('name', 'like', 'Super Admin%')->get()->each(fn ($role) => $role->permissions()->syncWithoutDetaching([$permission->id]));
    }

    public function down(): void
    {
        $id = DB::table('access_permissions')->where('slug', 'delete-logs')->value('id');
        DB::table('access_role_permissions')->where('permission_id', $id)->delete();
        DB::table('access_permissions')->where('id', $id)->delete();
    }
};
