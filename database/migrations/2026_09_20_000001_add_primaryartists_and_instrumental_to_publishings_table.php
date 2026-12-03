<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('publishings', function (Blueprint $table) {
            // Null on rows saved before this change: those read both values from their track.
            $table->json('primaryartists')->nullable()->after('performer');
            $table->boolean('instrumental')->default(false)->after('primaryartists');
        });
    }

    public function down(): void
    {
        Schema::table('publishings', function (Blueprint $table) {
            $table->dropColumn(['primaryartists', 'instrumental']);
        });
    }
};
