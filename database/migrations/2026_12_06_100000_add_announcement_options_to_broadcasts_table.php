<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Additive only: three nullable/defaulted columns, existing rows are untouched. */
    public function up(): void
    {
        Schema::table('broadcasts', function (Blueprint $table) {
            $table->boolean('show_in_announcement')->default(false)->after('selection_mode');
            $table->date('announcement_start')->nullable()->after('show_in_announcement');
            $table->date('announcement_end')->nullable()->after('announcement_start');
        });
    }

    public function down(): void
    {
        Schema::table('broadcasts', function (Blueprint $table) {
            $table->dropColumn(['show_in_announcement', 'announcement_start', 'announcement_end']);
        });
    }
};
