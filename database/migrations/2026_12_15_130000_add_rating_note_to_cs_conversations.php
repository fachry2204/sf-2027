<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Additive: the optional words an artist leaves with their stars. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cs_conversations', function (Blueprint $table) {
            $table->string('rating_note', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('cs_conversations', fn (Blueprint $table) => $table->dropColumn('rating_note'));
    }
};
