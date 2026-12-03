<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A recording as DESCRIBED FOR LICENSING — not one distributed through a release.
 *
 * Kept out of `tracks` deliberately. `tracks` and its ISRC drive royalty matching
 * and revenue attribution (ReportService::detectPerBatch), and those rows are
 * admin-verified at release verification. A publishing request's recording data
 * is user-typed and provisional; sharing one table would put unverified ISRCs
 * into the payout path.
 *
 * ISRC is stored NORMALISED (upper, no hyphens or spaces) and is unique, so a
 * second songwriter describing the same recording links to the existing row
 * rather than duplicating it.
 *
 * PERSONAL DATA (UU PDP; cf. split_sheet_establishments): `primaryartists` holds
 * performer names. They are kept while the purpose persists — an active licence
 * referencing this recording — and the row is deleted once no publishing request
 * references it (PublishingTrackService::deleteIfUnused). `publishing_id` is
 * provenance only and may point at a deleted request.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('publishing_tracks', function (Blueprint $table) {
            $table->id();

            $table->foreignId('profileid')->constrained('user_profiles')->cascadeOnDelete();
            $table->foreignId('split_sheet_id')->nullable()->constrained('split_sheets')->nullOnDelete();

            // Provenance: which request first described this recording. Deliberately
            // NOT an FK — the request is the origin, not the owner, and may be
            // deleted. Same pattern as split_sheet_establishments.publishing_id.
            $table->unsignedBigInteger('publishing_id')->nullable();

            $table->string('title');
            $table->string('other_title')->nullable();
            $table->json('primaryartists')->nullable();
            $table->boolean('instrumental')->default(false);
            $table->unsignedInteger('duration')->default(0);
            $table->unsignedBigInteger('genre')->nullable();
            $table->string('language', 3)->nullable();

            $table->string('isrc', 100)->unique();
            $table->string('iswc', 100)->nullable();
            $table->string('sample')->nullable();

            $table->timestamps();
            $table->index('split_sheet_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('publishing_tracks');
    }
};
