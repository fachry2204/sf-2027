<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

use App\Models\Release;

class ClearUnusedReleases implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new job instance.
     */
    public function __construct()
    {
        //
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $releases = Release::query()
            ->where('delete_by', '<', now())
            ->whereIn('status', ['draft', 'rejected'])
            ->get();

        foreach ($releases as $release) {
            $releaseTitle = $release->title;
            $releaseId = $release->id;

            try {
                $this->deleteExpiredRelease($release);

                Log::info("Release '{$releaseTitle}' deleted.", [
                    'reason'        => 'expired',
                    'model_id'      => $releaseId,
                    'model_type'    => get_class($release),
                ]);
            }
            catch (\Throwable $th) {
                Log::error("Failed to delete release '{$releaseTitle}'.", [
                    'release_title' => $releaseTitle,
                    'model_id'      => $releaseId,
                    'model_type'    => get_class($release),
                    'reason'        => 'expired',
                    'message'       => $th->getMessage(),
                    'stack'         => $th->getTraceAsString()
                ]);
            }
        }
    }

    /**
     * Delete an expired draft/rejected release without removing tracks that are
     * still referenced by another release or a publishing request.
     *
     * The v1 Release::delete() override deletes every attached track blindly,
     * which would cascade shared tracks out from under releases that still exist.
     * Tracks are swept here with a sharing guard, then the release row is
     * force-deleted so the override is not re-entered.
     */
    protected function deleteExpiredRelease(Release $release): void
    {
        DB::transaction(function () use ($release) {
            $release->load('tracks');

            $trackIds = $release->tracks
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();

            $keep = [];

            if ($trackIds !== []) {
                $heldByAnother = DB::table('release_track')
                    ->whereIn('track_id', $trackIds)
                    ->where('release_id', '!=', (int) $release->id)
                    ->pluck('track_id')
                    ->map(fn ($id) => (int) $id)
                    ->all();

                $heldByRequest = DB::table('publishings')
                    ->whereIn('track_id', $trackIds)
                    ->pluck('track_id')
                    ->map(fn ($id) => (int) $id)
                    ->all();

                $keep = array_flip(array_merge($heldByAnother, $heldByRequest));
            }

            foreach ($release->tracks as $track) {
                if (isset($keep[(int) $track->id])) {
                    continue;
                }

                $track->delete();
            }

            $release->cover?->delete();
            $release->thumbnail?->delete();
            $release->ipl?->delete();

            $release->forceDelete();
        });
    }
}
