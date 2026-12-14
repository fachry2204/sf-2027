<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Additive: conversation status, category and response times for the CRM, plus editable quick replies. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cs_conversations', function (Blueprint $table) {
            $table->string('status', 10)->default('new')->index();
            $table->string('category', 20)->nullable();
            $table->timestamp('waiting_since')->nullable();
            $table->timestamp('first_response_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
        });
        DB::table('cs_conversations')->where('awaiting_reply', true)->update(['waiting_since' => DB::raw('last_message_at')]);
        DB::table('cs_conversations')->where('awaiting_reply', false)->update(['status' => 'waiting']);

        Schema::create('cs_templates', function (Blueprint $table) {
            $table->id();
            $table->string('label', 80);
            $table->text('body');
            $table->timestamps();
        });
        foreach (config('cs-online.templates', []) as $label => $body) {
            DB::table('cs_templates')->insert(['label' => $label, 'body' => $body, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cs_templates');
        Schema::table('cs_conversations', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropColumn(['status', 'category', 'waiting_since', 'first_response_at', 'resolved_at']);
        });
    }
};
