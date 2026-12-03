<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('filestorage', function (Blueprint $table) {
            $table->timestamp('deletion_requested_at')->nullable()->after('profileid');
        });
    }

    public function down(): void
    {
        Schema::table('filestorage', function (Blueprint $table) {
            $table->dropColumn('deletion_requested_at');
        });
    }
};
