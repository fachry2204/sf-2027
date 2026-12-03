<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A second, mutually exclusive source for a request's recording data.
 *
 * Deliberately NOT a polymorphic track_type/track_id. `publishings` is shared
 * with v1, and App\Models\Publishing\Publishing::track() is a plain
 * belongsTo(Track::class, 'track_id') that ignores any type column — it would
 * resolve a publishing_tracks id against `tracks` and show an unrelated
 * recording on a v1 screen.
 *
 * So `track_id` keeps its exact meaning (the catalogue track the customer
 * selected) and its FK, and v1 simply sees null for publishing-sourced requests
 * — a state it already handles.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('publishings', function (Blueprint $table) {
            $table->foreignId('publishing_track_id')
                ->nullable()
                ->after('track_id')
                ->constrained('publishing_tracks')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('publishings', function (Blueprint $table) {
            $table->dropForeign(['publishing_track_id']);
            $table->dropColumn('publishing_track_id');
        });
    }
};
