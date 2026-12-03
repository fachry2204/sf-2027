<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Selective one-time backfill (NOT schema) for the publishing domain:
     * legacy publishings that never went through a signing round get an
     * admin_rejected round (#1) and their existing v1 signees are linked to it
     * as the round's roster. The request is set to 'rejected' (with the reason)
     * so the daily InvalidateExpiredRequest sweep (status=pending only) can
     * never touch it. Drafts (never submitted) and expired requests (already
     * ended on their own) keep their status.
     *
     * A publishing's split sheet is deliberately NOT created here. In v2 the
     * sheet is a product of ADMIN APPROVAL — ReviewService::approve() builds it
     * from the round's signees the moment a review is granted, and rejection
     * never creates one. These rounds are admin_rejected, so they never reach
     * approval and no sheet is warranted.
     *
     * It is SELECTIVE: a publishing that already has a signing round is left
     * exactly as it is.
     */
    public function up(): void
    {
        DB::transaction(function () {
            $this->backfillPublishingSigningRounds();
        });
    }

    /**
     * Legacy publishings that never went through a signing round. Give them an
     * admin_rejected round (#1) and link their existing v1 signees to it as the
     * round's roster — NOT a split sheet, which v2 creates only at admin approval.
     */
    protected function backfillPublishingSigningRounds(): void
    {
        $publishings = DB::table('publishings as p')
            ->whereNotExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('publishing_signing_rounds as r')
                    ->whereColumn('r.publishing_id', 'p.id');
            })
            ->get([
                'p.id',
                'p.status',
                'p.split_sheet_id',
                'p.due_date',
            ]);

        foreach ($publishings as $publishing) {
            $roundId = DB::table('publishing_signing_rounds')->insertGetId([
                'publishing_id' => $publishing->id,
                'split_sheet_id' => $publishing->split_sheet_id,
                'round_no' => 1,
                'status' => 'admin_rejected',
                'opened_at' => now(),
                'due_date' => $publishing->due_date ?? now()->addDays(5)->toDateString(),
                'closed_at' => now(),
                'reason' => 'Perubahan fitur publishing',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('publishing_signees')
                ->where('publishingid', $publishing->id)
                ->whereNull('signing_round_id')
                ->update(['signing_round_id' => $roundId]);

            // A draft was never submitted, and an expired request already ended on its own
            // (v1 expiry), so both keep their status — only a request that was still
            // live in the review flow is marked rejected.
            if (! in_array($publishing->status, ['draft', 'expired'], true)) {
                DB::table('publishings')
                    ->where('id', $publishing->id)
                    ->update([
                        'status' => 'rejected',
                        'reason' => 'Perubahan fitur publishing',
                    ]);
            }
        }
    }

    /**
     * Reverse migration — no-op: reverting would delete rounds that are
     * shareholder/user data. Atomicity during `up()` is handled by the enclosing
     * transaction.
     */
    public function down(): void
    {
        //
    }
};
