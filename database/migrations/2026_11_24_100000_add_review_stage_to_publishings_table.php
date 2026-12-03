<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('publishings', function (Blueprint $table) {
            // Admin-only progress inside `review`. A plain string, not an enum:
            // the status enum is shared with v1 and every change to it is a
            // table rewrite.
            $table->string('review_stage', 20)->nullable()->after('status');
            $table->string('publisher_code')->nullable()->after('review_stage');
        });
    }

    public function down(): void
    {
        Schema::table('publishings', function (Blueprint $table) {
            $table->dropColumn(['review_stage', 'publisher_code']);
        });
    }
};
