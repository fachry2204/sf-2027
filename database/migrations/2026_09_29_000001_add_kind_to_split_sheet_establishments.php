<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Staff may amend a split sheet. The sheet's members change; the evidence of
 * what was signed must not.
 *
 * `kind` separates the original establishment — written at approval, carrying a
 * signing_round_id and owning the signature files — from an amendment, which
 * carries neither. Inferring it from `signing_round_id IS NULL` would be fragile:
 * an establishment recorded without a round would read as an amendment, and
 * SignatureResolver would then resolve signatures against a row that owns none.
 *
 * Every existing row predates amendments, so every existing row is an original.
 * The column default covers that on MySQL, but the explicit UPDATE states the
 * intent and makes it assertable in a test.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('split_sheet_establishments', function (Blueprint $table) {
            $table->enum('kind', ['established', 'amended'])
                ->default('established')
                ->after('split_sheet_id');

            // Why staff amended it. Operator-written; must not carry personal
            // data beyond what the roster already holds (same rule as
            // publishing_histories.message).
            $table->text('reason')->nullable()->after('roster');
        });

        DB::table('split_sheet_establishments')->update(['kind' => 'established']);
    }

    public function down(): void
    {
        Schema::table('split_sheet_establishments', function (Blueprint $table) {
            $table->dropColumn(['kind', 'reason']);
        });
    }
};
