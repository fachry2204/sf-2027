<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The split sheet a publishing request uses (nullable). No FK constraint:
     * the sheet lives in the publishing domain and may outlive the request.
     */
    public function up(): void
    {
        Schema::table('publishings', function (Blueprint $table) {
            $table->unsignedBigInteger('split_sheet_id')->nullable()->after('id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('publishings', function (Blueprint $table) {
            $table->dropColumn('split_sheet_id');
        });
    }
};
