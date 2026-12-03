<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Proof of how an established split sheet was agreed, owned by the SHEET rather
 * than by the request that produced it.
 *
 * A request may be deleted at any status, including completed. The sheet it
 * established outlives it and keeps deciding who gets paid — so without this,
 * deleting a completed request would leave an active royalty split with no
 * record that anyone consented to it. Signature files are re-owned to this row
 * at approval so the FK cascade on publishing_signees cannot take them.
 *
 * Retention (UU PDP; see DI-1 in docs/deferred-items.md): the roster holds
 * signee personal data, kept because the original purpose — an active royalty
 * split — still persists. It is erased when the SHEET is deleted, not when the
 * request is. That is the correct boundary.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('split_sheet_establishments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('split_sheet_id')->constrained()->cascadeOnDelete();

            // Deliberately NOT foreign keys: the request is the origin, not the
            // owner, and may be deleted. An FK would either block that delete or
            // null the provenance. These are historical references that may point
            // at rows which no longer exist — correct for an audit record.
            $table->unsignedBigInteger('publishing_id')->nullable();
            $table->unsignedBigInteger('signing_round_id')->nullable();

            $table->foreignId('established_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('established_at');

            // The roster as agreed: name, email, role, share, accepted_at per signee.
            $table->json('roster');

            $table->timestamps();
            $table->index('split_sheet_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('split_sheet_establishments');
    }
};
