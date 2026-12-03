<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lifecycle and admin-action trail for a publishing request, mirroring
 * release_histories.
 *
 * Admin edits to a v2 request are deliberately unrestricted — staff may change
 * the roster, the recording or the status at any point in a request's life. That
 * makes this table the record of record: without it, an admin change to a request
 * whose sheet is already established leaves nothing showing it happened.
 *
 * `publishing_id` is deliberately NOT a foreign key. The case this table exists
 * for is precisely a request that is later deleted; an FK would either block that
 * delete or take the trail with it. Same pattern as
 * split_sheet_establishments.publishing_id: a historical reference that may point
 * at a row which no longer exists.
 *
 * `message` is operator-written and must not carry personal data beyond what the
 * request already shows.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('publishing_histories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('publishing_id')->nullable()->index();
            $table->string('action');
            $table->text('message');
            $table->enum('type', ['waiting', 'accepted', 'rejected'])->default('waiting');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('publishing_histories');
    }
};
