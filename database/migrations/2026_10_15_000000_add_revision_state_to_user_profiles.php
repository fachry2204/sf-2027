<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_profiles', function (Blueprint $table) {
            $table->enum('status', ['verified', 'blocked', 'pending', 'needs_revision'])
                ->default('pending')
                ->change();
            $table->json('revision_items')->nullable()->after('reason');
        });
    }

    public function down(): void
    {
        Schema::table('user_profiles', function (Blueprint $table) {
            $table->dropColumn('revision_items');
            $table->enum('status', ['verified', 'blocked', 'pending'])->default('pending')->change();
        });
    }
};