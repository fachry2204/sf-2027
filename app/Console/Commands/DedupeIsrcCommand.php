<?php

namespace App\Console\Commands;

use App\Models\Track;
use App\V2\Domains\Aggregator\Models\Track as V2Track;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DedupeIsrcCommand extends Command
{
    protected $signature = 'tracks:dedupe-isrc
        {group? : ISRC value (e.g. "IDUM70600001") or a track id to report/merge only that group. Omit to scan all.}
        {--all : Auto-merge every safe duplicate (identity-equal and no report/publishing history).}
        {--yes : Skip the confirmation prompt when merging.}';

    protected $description = 'Find tracks sharing an ISRC and flag duplicates that are safe to merge or need manual review';

    /**
     * Metadata columns that define track identity of the musical work.
     * JSON columns are normalized (arrays sorted) before comparison.
     */
    protected array $identityColumns = [
        'title',
        'titlelang',
        'version',
        'genre',
        'subgenre',
        'primaryartists',
        'featuredartists',
        'contributors',
        'productions',
        'composer',
        'instrumental',
        'lyrics',
        'lyriclang',
        'explicit',
        'songwriter',
        'isrc',
        'duration',
        'iswc',
        'writer_percentage',
        'songwriters',
    ];

    protected array $jsonColumns = [
        'primaryartists',
        'featuredartists',
        'contributors',
        'productions',
        'songwriters',
    ];

    public function handle(): int
    {
        $groups = $this->duplicateIsrcGroups();

        if ($groups->isEmpty()) {
            $this->info(' No duplicated ISRCs found.');

            return Command::SUCCESS;
        }

        $groups = $this->filterGroup($groups);

        if ($groups->isEmpty()) {
            $this->warn(' No duplicate ISRC group matches the given value.');

            return Command::FAILURE;
        }

        $rows = [];

        foreach ($groups as $group) {
            $rows = array_merge($rows, $this->classifyGroup($group));
        }

        $this->renderReport($rows);

        $auto = collect($rows)->where('status', 'AUTO');

        $shouldMerge = $this->option('all')
            || ($this->argument('group') && $this->option('yes'));

        if ($shouldMerge && $auto->isNotEmpty()) {
            $this->mergeRows($auto);
        } elseif ($shouldMerge) {
            $this->comment(' Nothing is safe to auto-merge. The remaining duplicates need manual review.');
        } else {
            $this->comment(' Run with --all to auto-merge every safe duplicate.');
            $this->comment(' Or pass an ISRC/track id plus --yes to merge just that group.');
        }

        return Command::SUCCESS;
    }

    /**
     * Duplicate track groups keyed by their ISRC. Groups are scoped to a single
     * profile (profileid) so the same ISRC held by two different owners never
     * ends up in one group — cross-profile ISRCs are surfaced separately and
     * treated as manual.
     */
    protected function duplicateIsrcGroups(): Collection
    {
        return DB::table('tracks')
            ->where('isrc', '!=', '')
            ->whereNotNull('isrc')
            ->select('isrc', 'profileid', DB::raw('GROUP_CONCAT(id ORDER BY id SEPARATOR ",") as ids'))
            ->groupBy('isrc', 'profileid')
            ->havingRaw('COUNT(*) > 1')
            ->orderBy('isrc')
            ->get()
            ->map(fn ($row) => [
                'isrc' => $row->isrc,
                'profileid' => $row->profileid,
                'ids' => array_map('intval', explode(',', $row->ids)),
            ])
            ->values();
    }

    /**
     * ISRCs that appear under more than one profile. Merging across profiles is
     * never auto-attempted; these are reported for manual review instead.
     */
    protected function crossProfileIsrcCodes(): Collection
    {
        return DB::table('tracks')
            ->where('isrc', '!=', '')
            ->whereNotNull('isrc')
            ->select('isrc')
            ->groupBy('isrc')
            ->havingRaw('COUNT(DISTINCT profileid) > 1')
            ->pluck('isrc');
    }

    protected function filterGroup(Collection $groups): Collection
    {
        $group = $this->argument('group');

        if (! $group) {
            return $groups;
        }

        $isrc = ctype_digit($group)
            ? DB::table('tracks')->where('id', (int) $group)->value('isrc')
            : $group;

        return $groups->filter(fn ($g) => $g['isrc'] === $isrc)->values();
    }

    /**
     * Classify each duplicate (everything except the earliest track) into AUTO or MANUAL.
     */
    protected function classifyGroup(array $group): array
    {
        $canonicalId = $group['ids'][0];
        $tracks = DB::table('tracks')
            ->whereIn('id', $group['ids'])
            ->orderBy('id')
            ->get()
            ->keyBy('id');

        $canonical = $tracks->get($canonicalId);
        $canonicalColumns = $this->normalizedColumns($canonical);

        $audioByTrack = $this->audioFilesFor($group['ids']);
        $releaseByTrack = $this->releaseLinksFor($group['ids']);
        // Releases referenced by more than one track in this group. Merging any
        // of those tracks would leave the release with duplicate rows pointing
        // at the canonical, so every involved track is unsafe to auto-merge.
        $conflictingReleases = array_keys(array_filter(
            array_count_values(array_merge(...array_values($releaseByTrack)) ?: []),
            fn ($count) => $count > 1
        ));

        $rows = [];

        foreach (array_slice($group['ids'], 1) as $dupId) {
            $dup = $tracks->get($dupId);

            $diffColumns = array_keys(array_diff_assoc(
                $this->normalizedColumns($dup),
                $canonicalColumns
            ));

            $reasons = [];

            if ($diffColumns !== []) {
                $reasons[] = 'differs: '.implode(', ', $diffColumns);
            }

            foreach ($this->historyFor($dupId) as $table => $count) {
                if ($count > 0) {
                    $reasons[] = "{$table}: {$count}";
                }
            }

            if ($this->hasReleaseCollision($releaseByTrack[$dupId] ?? [], $conflictingReleases)) {
                $reasons[] = 'release would hold both tracks';
            }

            $status = $reasons === [] ? 'AUTO' : 'MANUAL';

            $rows[] = [
                'isrc' => $group['isrc'],
                'profileid' => $group['profileid'],
                'track' => "#{$dupId} · {$dup->title}",
                'canonical' => "#{$canonicalId} · {$canonical->title}",
                'audio' => (($audioByTrack[$canonicalId] ?? null) === ($audioByTrack[$dupId] ?? null)) ? 'same' : 'different',
                'status' => $status,
                'reason' => $reasons === [] ? 'safe to merge' : implode(', ', $reasons),
            ];
        }

        return $rows;
    }

    /**
     * Normalized per-column values used to compare track identity.
     */
    protected function normalizedColumns(object $row): array
    {
        $data = [];

        foreach ($this->identityColumns as $column) {
            $raw = $row->{$column} ?? null;

            $value = in_array($column, $this->jsonColumns, true)
                ? json_decode((string) $raw, true)
                : $raw;

            $data[$column] = $this->normalizeValue($value);
        }

        return $data;
    }

    protected function normalizeValue(mixed $value): string
    {
        if (is_null($value) || $value === '' || $value === []) {
            return '';
        }

        if (is_array($value)) {
            return (string) json_encode($this->normalizeArray($value));
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return (string) $value;
    }

    protected function normalizeArray(array $array): array
    {
        foreach ($array as $key => $value) {
            if (is_array($value)) {
                $array[$key] = $this->normalizeArray($value);
            }
        }

        if (array_is_list($array)) {
            sort($array);
        } else {
            ksort($array);
        }

        return $array;
    }

    /**
     * Count of reporting/publishing rows referencing a track — anything here makes a merge risky.
     */
    protected function historyFor(int $trackId): array
    {
        return [
            'report_rows' => DB::table('report_rows')->where('trackid', $trackId)->count(),
            'report_aggregates' => DB::table('report_aggregate_tracks')->where('trackid', $trackId)->count(),
            'publishings' => DB::table('publishings')->where('track_id', $trackId)->count(),
        ];
    }

    /**
     * Audio file ids keyed by owner track id (only the audio "file" againts the owner morph).
     */
    protected function audioFilesFor(array $trackIds): array
    {
        return DB::table('files')
            ->where('owner_type', Track::class)
            ->whereIn('owner_id', $trackIds)
            ->pluck('id', 'owner_id')
            ->toArray();
    }

    /**
     * Map of track id -> set of release ids linking to that track.
     */
    protected function releaseLinksFor(array $trackIds): array
    {
        return DB::table('release_track')
            ->whereIn('track_id', $trackIds)
            ->get(['release_id', 'track_id'])
            ->groupBy('track_id')
            ->map(fn (Collection $rows) => $rows->pluck('release_id')->all())
            ->toArray();
    }

    /**
     * True if the duplicate shares a release that is referenced by another track in the same group.
     */
    protected function hasReleaseCollision(array $dupReleases, array $conflictingReleases): bool
    {
        return count(array_intersect($dupReleases, $conflictingReleases)) > 0;
    }

    protected function renderReport(array $rows): void
    {
        $grouped = collect($rows)->groupBy('isrc');

        foreach ($grouped as $isrc => $groupRows) {
            $this->newLine();
            $this->warn(" ISRC {$isrc}");

            $this->table(
                ['Profile', 'Track', 'Canonical', 'Audio', 'Status', 'Reason'],
                $groupRows->map(fn ($r) => [
                    '#'.($r['profileid'] ?? 'NULL'),
                    $r['track'],
                    $r['canonical'],
                    $r['audio'],
                    $r['status'],
                    $r['reason'],
                ])->toArray()
            );
        }

        $differences = collect($rows)->where('audio', 'different')->count();

        $this->newLine();
        $this->info(' Summary: '.collect($rows)->where('status', 'AUTO')->count().' safe to auto-merge, '.collect($rows)->where('status', 'MANUAL')->count().' need manual review.');

        $crossProfile = $this->crossProfileIsrcCodes();
        if ($crossProfile->isNotEmpty()) {
            $this->warn(' Cross-profile ISRCs (same recording under multiple owners) are NEVER auto-merged — review manually: '.$crossProfile->implode(', ').'.');
        }

        if ($differences > 0) {
            $this->warn(' '.$differences.' duplicate(s) point at a different audio file — review before deleting.');
        }
    }

    protected function mergeRows(Collection $rows): void
    {
        $currentMode = $this->option('all') ? 'ALL' : 'SPECIFIC GROUP';
        $this->warn(" MERGE MODE ({$currentMode}) — merging {$rows->count()} duplicate(s).");

        if (! $this->option('yes')) {
            $this->newLine();
            if (! $this->confirm('Repoint release_track and delete these duplicate tracks (and their audio)?')) {
                $this->comment(' Merge cancelled. Nothing was changed.');

                return;
            }
        }

        $bar = $this->output->createProgressBar($rows->count());
        $bar->start();

        foreach ($rows as $row) {
            preg_match('/^#(\d+)/', $row['canonical'], $canonicalMatch);
            preg_match('/^#(\d+)/', $row['track'], $dupMatch);

            $this->mergeOne((int) $canonicalMatch[1], (int) $dupMatch[1]);
            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);
        $this->info(" Merged {$rows->count()} duplicate(s).");
    }

    protected function mergeOne(int $canonicalId, int $dupId): void
    {
        DB::transaction(function () use ($canonicalId, $dupId) {
            // Hard safety net: never merge tracks owned by different profiles.
            $profiles = DB::table('tracks')
                ->whereIn('id', [$canonicalId, $dupId])
                ->pluck('profileid', 'id')
                ->all();

            if (count($profiles) !== 2 || ($profiles[$canonicalId] ?? null) !== ($profiles[$dupId] ?? null)) {
                throw new \RuntimeException(
                    "Refusing to merge track #{$dupId} into #{$canonicalId}: they belong to different profiles."
                );
            }

            DB::table('release_track')
                ->where('track_id', $dupId)
                ->update(['track_id' => $canonicalId]);

            // Delete the duplicate through the v2 track model. Its delete() flags the
            // track's filestorage rows with deletion_requested_at (FTP-independent) and
            // removes the track row; physical storage is purged later by the
            // storage:purge-pending-deletes command, so an offline FTP never blocks a merge.
            V2Track::query()->find($dupId)?->delete();
        });
    }
}
