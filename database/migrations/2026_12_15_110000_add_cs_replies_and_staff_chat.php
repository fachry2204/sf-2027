<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Additive: quoting a chat message, handing a chat to the AI, and private messages between staff. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cs_messages', function (Blueprint $table) {
            $table->unsignedBigInteger('reply_to_id')->nullable();
        });

        Schema::table('cs_conversations', function (Blueprint $table) {
            $table->boolean('ai_assigned')->default(false);
        });

        Schema::create('cs_staff_messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('from_id')->index();
            $table->unsignedBigInteger('to_id')->index();
            $table->text('body');
            $table->unsignedBigInteger('reply_to_id')->nullable();
            $table->unsignedBigInteger('conversation_id')->nullable(); // the artist chat it was forwarded from
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cs_staff_messages');
        Schema::table('cs_conversations', fn (Blueprint $table) => $table->dropColumn('ai_assigned'));
        Schema::table('cs_messages', fn (Blueprint $table) => $table->dropColumn('reply_to_id'));
    }
};
