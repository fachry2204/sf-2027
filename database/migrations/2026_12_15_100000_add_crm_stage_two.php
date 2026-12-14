<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Additive: chat channel and rating, tickets, knowledge base articles and artist tags. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cs_conversations', function (Blueprint $table) {
            $table->string('channel', 5)->default('wa')->index(); // wa | web
            $table->unsignedTinyInteger('rating')->nullable();
            $table->timestamp('rating_asked_at')->nullable();
            $table->timestamp('auto_replied_at')->nullable();
        });

        Schema::create('cs_tickets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('conversation_id')->nullable()->index();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('subject', 150);
            $table->text('description')->nullable();
            $table->string('category', 20)->nullable();
            $table->string('priority', 10)->default('normal');
            $table->string('status', 10)->default('open')->index();
            $table->unsignedBigInteger('assigned_to')->nullable()->index();
            $table->date('due_on')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('cs_articles', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->string('category', 20)->nullable();
            $table->text('body');
            $table->boolean('ai_allowed')->default(false); // read by the AI stage, not yet
            $table->timestamps();
        });

        Schema::create('cs_tags', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('name', 30)->index();
            $table->unique(['user_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cs_tags');
        Schema::dropIfExists('cs_articles');
        Schema::dropIfExists('cs_tickets');
        Schema::table('cs_conversations', function (Blueprint $table) {
            $table->dropIndex(['channel']);
            $table->dropColumn(['channel', 'rating', 'rating_asked_at', 'auto_replied_at']);
        });
    }
};
