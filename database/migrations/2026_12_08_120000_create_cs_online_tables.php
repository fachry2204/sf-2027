<?php

use App\Models\Access\Permission;
use App\Models\Access\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Additive: CS Online WhatsApp inbox (messages arrive through the MPWA webhook)
 * and the `manage-cs` permission, granted to Super Admin.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cs_conversations', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 30)->unique();
            $table->string('name', 150)->nullable();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->unsignedBigInteger('assigned_to')->nullable()->index();
            $table->string('priority', 10)->default('normal');
            $table->unsignedInteger('unread_count')->default(0);
            $table->boolean('awaiting_reply')->default(false);
            $table->string('last_preview', 190)->nullable();
            $table->timestamp('last_message_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('cs_messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('conversation_id')->index();
            $table->string('direction', 3); // in | out
            $table->text('body')->nullable();
            $table->string('media_path', 190)->nullable();
            $table->string('wa_id', 100)->nullable()->index();
            $table->string('status', 10); // received | sending | sent | failed
            $table->string('error', 190)->nullable();
            $table->unsignedBigInteger('sent_by')->nullable();
            $table->timestamps();
        });

        Schema::create('cs_activities', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('conversation_id')->index();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action', 40);
            $table->string('detail', 190)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        $permission = Permission::firstOrCreate(['slug' => 'manage-cs'], [
            'name' => 'CS Online',
            'description' => 'Read and reply to WhatsApp chats in CS Online',
            'category' => 'communication',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Role::where('name', 'Super Admin')->first()?->permissions()->syncWithoutDetaching([$permission->id]);
    }

    public function down(): void
    {
        Schema::dropIfExists('cs_activities');
        Schema::dropIfExists('cs_messages');
        Schema::dropIfExists('cs_conversations');
        $id = DB::table('access_permissions')->where('slug', 'manage-cs')->value('id');
        DB::table('access_role_permissions')->where('permission_id', $id)->delete();
        DB::table('access_permissions')->where('id', $id)->delete();
    }
};
