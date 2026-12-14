<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Additive: when staff took a chat, so the AI stays out of it during office hours. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cs_conversations', function (Blueprint $table) {
            $table->timestamp('staff_held_at')->nullable();
        });
        // Chats staff are already answering stay theirs.
        DB::statement("UPDATE cs_conversations c SET staff_held_at = (SELECT MAX(m.created_at) FROM cs_messages m WHERE m.conversation_id = c.id AND m.direction = 'out' AND m.sent_by IS NOT NULL) WHERE c.status <> 'done'");
    }

    public function down(): void
    {
        Schema::table('cs_conversations', fn (Blueprint $table) => $table->dropColumn('staff_held_at'));
    }
};
