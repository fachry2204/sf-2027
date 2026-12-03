<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Selective one-time backfill (NOT schema) for the aggregator domain: a
     * track with songwriter data but no split sheet gets a sheet + members.
     *
     * It is SELECTIVE: a track already linked to a split sheet is left exactly
     * as it is, which lets it run safely against a DB where some records already
     * went through v2 and some did not.
     *
     * The whole run happens in ONE transaction: if any record fails, every
     * sheet created so far rolls back, so a partial migration is never left
     * behind and a retry starts clean.
     */
    public function up(): void
    {
        DB::transaction(function () {
            $this->backfillTrackSplitSheets();
        });
    }

    /**
     * Tracks with a songwriter roster but no split sheet yet. Mirrors the
     * 2026_08_18_100004 backfill exactly so the two never disagree.
     */
    protected function backfillTrackSplitSheets(): void
    {
        $tracks = DB::table('tracks')
            ->whereNotNull('songwriters')
            ->where('songwriters', '!=', '[]')
            ->whereNull('split_sheet_id')
            ->get(['id', 'profileid', 'title', 'iswc', 'songwriters']);

        foreach ($tracks as $track) {
            $roster = json_decode($track->songwriters, true);
            if (! is_array($roster) || $roster === []) {
                continue;
            }

            $released = DB::table('releases')
                ->join('release_track', 'releases.id', '=', 'release_track.release_id')
                ->where('release_track.track_id', $track->id)
                ->value('releases.status') === 'released';

            $sheetId = DB::table('split_sheets')->insertGetId([
                'profileid' => $track->profileid,
                'title' => $track->title,
                'internal_number' => 'SS-'.str_pad((string) $track->id, 6, '0', STR_PAD_LEFT),
                'iswc' => $track->iswc ?? null,
                'track_id' => $track->id,
                'state' => $released ? 'ready' : 'open',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($roster as $writer) {
                DB::table('split_sheet_members')->insert([
                    'split_sheet_id' => $sheetId,
                    'name' => $writer['name'] ?? '',
                    'role' => $writer['role'] ?? 'author',
                    'email' => $writer['email'] ?? null,
                    'share' => $writer['share'] ?? null,
                    'ktp_num' => $writer['ktp_num'] ?? null,
                    'phone' => $writer['phone'] ?? null,
                    'publisher' => $writer['publisher'] ?? null,
                    'lmk' => $writer['lmk'] ?? null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::table('tracks')->where('id', $track->id)->update([
                'split_sheet_id' => $sheetId,
            ]);
        }
    }

    /**
     * Reverse migration — no-op: reverting would delete split sheets and
     * members that are shareholder/user data (same rationale as the
     * 2026_08_18_100004 backfill). Atomicity during `up()` is handled by the
     * enclosing transaction.
     */
    public function down(): void
    {
        //
    }
};
