<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When staff changed a signee's terms AFTER they had signed.
 *
 * Staff may correct a roster at any point, and no re-signing is required —
 * consent is handled by contacting the songwriter directly. But approval
 * freezes the signees into split_sheet_establishments.roster together with
 * their signature files, and that record's whole job is to be true later.
 * Without this it would assert that the corrected roster is what was signed,
 * with a real signature image attached to terms the person never saw.
 *
 * Null means the row is exactly as the songwriter accepted it. Set means: they
 * signed, then staff changed something material.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('publishing_signees', function (Blueprint $table) {
            $table->timestamp('edited_after_signing_at')
                ->nullable()
                ->after('signed_on_behalf_reason');
        });
    }

    public function down(): void
    {
        Schema::table('publishing_signees', function (Blueprint $table) {
            $table->dropColumn('edited_after_signing_at');
        });
    }
};
