<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    /**
     * One-time data backfill (NOT schema): migrate each existing track's
     * `songwriters` JSON into a split sheet + members, then link the track via
     * split_sheet_id. Runs once at deploy; tracks already linked are skipped.
     *
     * down() is intentionally a no-op: reverting would delete user data.
     */
    public function up(): void
    {
        DB::transaction(function () {
            $tracks = DB::table('tracks')
                ->whereNotNull('songwriters')
                ->where('songwriters', '!=', '[]')
                ->whereNull('split_sheet_id')
                ->get();

            foreach ($tracks as $track) {
                $roster = json_decode($track->songwriters, true);
                if (!is_array($roster) || $roster === []) {
                    continue;
                }

                $release = DB::table('releases')
                    ->select('releases.status as status')
                    ->join('release_track', 'releases.id', '=', 'release_track.release_id')
                    ->where('release_track.track_id', $track->id)
                    ->first();

                $sheetId = DB::table('split_sheets')->insertGetId([
                    'profileid' => $track->profileid,
                    'title' => $track->title,
                    'internal_number' => 'SS-' . str_pad((string) $track->id, 6, '0', STR_PAD_LEFT),
                    'iswc' => $track->iswc ?? null,
                    'track_id' => $track->id,
                    'state' => $release?->status === 'released' ? 'ready' : 'open',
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
        });
    }

    /**
     * Reverse the migrations — no-op: this is a data backfill, reverting would
     * delete user data.
     */
    public function down(): void
    {
        //
    }
};
