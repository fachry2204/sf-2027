<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Records whether a release's copy of a track came from the "use existing
     * track" picker (attached) rather than being newly created. The flag lives
     * on the pivot because attach does not create a new track row — the linkage
     * is inherently per-release.
     */
    public function up(): void
    {
        Schema::table('release_track', function (Blueprint $table) {
            $table->boolean('is_existing')->default(false)->after('track_order');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('release_track', function (Blueprint $table) {
            $table->dropColumn('is_existing');
        });
    }
};
