<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who actually signed.
 *
 * Until now a staff member who signed for a songwriter used the guest token
 * link, which carries no admin scope — the row came out indistinguishable from
 * the songwriter's own act, and ReviewService::recordEstablishment() then froze
 * that misattribution into the evidence roster.
 *
 * Null means the songwriter signed for themselves, which is every existing row.
 *
 * Retention (UU PDP; see DI-1 in docs/deferred-items.md): `signed_on_behalf_reason`
 * is operator-written free text about a named third party's consent, and is
 * therefore personal data in its own right — more so than the roster fields beside
 * it, which only restate what the request already shows. It is retained for as long
 * as the agreement it evidences: erased with the signee row when the request is
 * deleted, and copied into split_sheet_establishments.roster at approval so it
 * survives that deletion for as long as the SHEET does. That is the same boundary
 * the establishment table already draws.
 *
 * Accepted as a known exposure rather than resolved: the classification register
 * DI-1 calls for still does not exist, and the value of holding the consent record
 * was judged to outweigh it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('publishing_signees', function (Blueprint $table) {
            $table->foreignId('signed_by_user_id')
                ->nullable()
                ->after('accepted_at')
                ->constrained('users')
                ->nullOnDelete();

            $table->text('signed_on_behalf_reason')->nullable()->after('signed_by_user_id');
        });
    }

    public function down(): void
    {
        Schema::table('publishing_signees', function (Blueprint $table) {
            $table->dropConstrainedForeignId('signed_by_user_id');
            $table->dropColumn('signed_on_behalf_reason');
        });
    }
};
