<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('publishing_signing_rounds', function (Blueprint $table) {
            $table->enum('status', ['open', 'completed', 'rejected', 'admin_rejected', 'cancelled', 'expired'])
                ->default('open')
                ->change();
        });
    }

    public function down(): void
    {
        // Keep the rows valid for the narrower enum.
        DB::table('publishing_signing_rounds')->where('status', 'admin_rejected')->update(['status' => 'rejected']);

        Schema::table('publishing_signing_rounds', function (Blueprint $table) {
            $table->enum('status', ['open', 'completed', 'rejected', 'cancelled', 'expired'])
                ->default('open')
                ->change();
        });
    }
};
