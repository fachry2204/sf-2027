<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Split sheets: a songwriter split that can be reused across releases and
     * publishing requests. profileid marks the creator; members (by email) can
     * also access it. State starts 'open' and publishing flips it to
     * 'established' once every signee signs.
     */
    public function up(): void
    {
        Schema::create('split_sheets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('profileid')->nullable()->constrained(
                table: 'user_profiles',
                column: 'id'
            )->onDelete('set null');
            $table->string('title');
            $table->string('internal_number')->nullable();
            $table->string('iswc')->nullable();
            $table->foreignId('track_id')->nullable()->constrained(
                table: 'tracks',
                column: 'id'
            )->onDelete('set null');
            $table->enum('state', ['open', 'ready', 'established'])->default('open');
            $table->string('lock_reason')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('split_sheets');
    }
};
