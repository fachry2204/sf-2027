<?php

namespace App\V2\Domains\Aggregator\Services;

use App\Models\File;
/**
 * v1 dependency: the morph keys stored in files.owner_type. The v2 Release and
 * Track do not extend v1, so their ::class would match no File rows.
 */
use App\Models\Release as ReleaseV1;
use App\Models\Track as TrackV1;
use App\V2\Domains\Aggregator\Models\Release;
use App\V2\Domains\Aggregator\Models\Track;
use App\V2\Domains\Publishing\Models\Publishing;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Hard delete of a v2 release, at any status.
 *
 * A track is deleted only when nothing else uses it: no other release, and no
 * publishing request. publishings.track_id is nullOnDelete, so the database
 * would happily detach a request from a track we delete rather than refusing —
 * the check has to happen here, not be inferred from a constraint failure.
 *
 * Files go through the Eloquent model because File::delete() is overridden to
 * clear the local disk and the FTP backup; a raw delete would orphan both.
 * Previously destroy() detached tracks without deleting them, which left them
 * permanently invisible (TrackService::getAvailableTracks filters on
 * whereHas('releases')) while still holding files and a split_sheet_id.
 */
class ReleaseDeletionService
{
    public function delete(Release $release, int $actorId): void
    {
        $release->load('tracks');

        $context = [
            'admin_id' => $actorId,
            'release_id' => $release->id,
            'title' => $release->title,
            'status' => $release->status,
            'profile_id' => $release->profileid,
            'track_count' => $release->tracks->count(),
        ];

        $doomed = $this->unusedElsewhere($release);

        $deleted = DB::transaction(function () use ($release, $doomed) {
            $deleted = [];

            foreach ($doomed as $track) {
                $this->deleteFilesOf(TrackV1::class, (int) $track->id);
                Track::whereKey($track->id)->delete();
                $deleted[] = (int) $track->id;
            }

            $this->deleteFilesOf(ReleaseV1::class, (int) $release->id);

            $release->tracks()->detach();
            $release->delete();

            return $deleted;
        });

        Log::info('Release deleted by admin.', $context + ['tracks_deleted' => $deleted]);
    }

    /**
     * What delete() would destroy, for the confirmation dialog. Same traversal,
     * nothing written.
     */
    public function preview(Release $release): array
    {
        $doomed = $this->unusedElsewhere($release);

        return [
            'title' => $release->title,
            'status' => $release->status,
            'tracks_deleted' => $doomed->pluck('title')->values()->all(),
            'tracks_kept' => $release->tracks->count() - $doomed->count(),
            'files' => $this->fileCountFor(ReleaseV1::class, [(int) $release->id])
                + $this->fileCountFor(TrackV1::class, $doomed->pluck('id')->map(fn ($id) => (int) $id)->all()),
        ];
    }

    /**
     * The release's tracks that nothing else uses: no other release holds them,
     * and no publishing request points at them.
     *
     * Two queries for the whole release rather than two per track — preview()
     * and delete() each walk this, so a 20-track album was costing ~80 round
     * trips across a single confirm-then-delete.
     *
     * @return \Illuminate\Support\Collection<int, Track>
     */
    protected function unusedElsewhere(Release $release): Collection
    {
        $release->loadMissing('tracks');
        $trackIds = $release->tracks->pluck('id')->map(fn ($id) => (int) $id);

        if ($trackIds->isEmpty()) {
            return collect();
        }

        $heldByAnother = DB::table('release_track')
            ->whereIn('track_id', $trackIds)
            ->where('release_id', '!=', (int) $release->id)
            ->pluck('track_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        // publishings.track_id is nullOnDelete, so the database would silently
        // detach rather than refuse — the check has to happen here.
        $heldByRequest = Publishing::whereIn('track_id', $trackIds)
            ->pluck('track_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $keep = array_flip(array_merge($heldByAnother, $heldByRequest));

        return $release->tracks->reject(fn ($track) => isset($keep[(int) $track->id]))->values();
    }

    /**
     * Every file type the row owns — cover/ipl/thumbnail, or full/trimmed.
     *
     * owner_type is the v1 class string in both cases: the v2 models are not
     * morph-registered, and Release::getCoverAttribute() / Track::fullFile()
     * both query for the v1 names.
     */
    protected function deleteFilesOf(string $ownerType, int $ownerId): void
    {
        File::where('owner_type', $ownerType)->where('owner_id', $ownerId)
            ->get()->each->delete();
    }

    /** @param  array<int, int>  $ownerIds */
    protected function fileCountFor(string $ownerType, array $ownerIds): int
    {
        if ($ownerIds === []) {
            return 0;
        }

        return File::where('owner_type', $ownerType)->whereIn('owner_id', $ownerIds)->count();
    }
}
