<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profile_rate_history', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('profileid');
            $table->unsignedSmallInteger('aggregator_rate');
            $table->date('effective_from');
            $table->timestamps();
            $table->unique(['profileid', 'effective_from']);
        });

        Schema::table('report_imports', function (Blueprint $table) {
            // Aggregators are now managed in Settings, so the source is no longer a fixed list.
            $table->string('source', 50)->nullable()->change();
            $table->string('currency', 3)->nullable()->after('source');
        });

        // The starting list; from here on it is managed in Settings > Aggregators.
        DB::table('app_settings')->insertOrIgnore([
            'key' => 'aggregators',
            'value' => json_encode(['believe' => ['name' => 'Believe'], 'soundon' => ['name' => 'SoundOn'], 'lokamusik' => ['name' => 'Lokamusik']]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('profile_rate_history');
        Schema::table('report_imports', function (Blueprint $table) {
            $table->dropColumn('currency');
        });
    }
};
