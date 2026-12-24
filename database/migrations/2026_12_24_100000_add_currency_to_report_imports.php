<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Existing reports were all entered as EUR, so EUR stays the default.
        Schema::table('report_imports', function (Blueprint $table) {
            $table->string('currency', 3)->default('EUR')->after('idr_rate');
        });
    }

    public function down(): void
    {
        Schema::table('report_imports', function (Blueprint $table) {
            $table->dropColumn('currency');
        });
    }
};
