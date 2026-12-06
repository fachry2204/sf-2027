<?php

use App\Models\Access\Permission;
use App\Models\Access\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Additive: key/value settings (the Gemini API key is stored encrypted by the app)
 * and the `manage-settings` permission, granted to Super Admin only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique();
            $table->longText('value')->nullable();
            $table->timestamps();
        });

        $permission = Permission::firstOrCreate(['slug' => 'manage-settings'], [
            'name' => 'Manage Settings',
            'description' => 'Change platform settings, including the AI (Gemini) key and model',
            'category' => 'system',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Role::where('name', 'Super Admin')->first()?->permissions()->syncWithoutDetaching([$permission->id]);
    }

    public function down(): void
    {
        Schema::dropIfExists('app_settings');
        // Permission::roles() is typed for a relation class that does not exist, so use the tables.
        $id = DB::table('access_permissions')->where('slug', 'manage-settings')->value('id');
        DB::table('access_role_permissions')->where('permission_id', $id)->delete();
        DB::table('access_permissions')->where('id', $id)->delete();
    }
};
