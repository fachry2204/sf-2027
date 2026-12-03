<?php

namespace App\V2\Domains\Publishing\Services;

use App\Models\User\User;
use App\V2\Domains\Publishing\Models\Publishing;
use App\V2\Domains\Publishing\Models\PublishingTrack;
use App\V2\Domains\Publishing\Models\SplitSheet;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Owns the lifecycle of a request's described recording.
 *
 * Records appear when a request reaches `completed` — by admin approval or by a
 * raw status write, both of which pass through PublishingObserver. A draft never
 * carries one, so there is no provisional state to detect when it is reopened.
 */
class PublishingTrackService
{
    public function __construct(private readonly SplitSheetPresenter $presenter)
    {
    }

    /**
     * Attach a recording to a completed request: reuse the row that already
     * describes this ISRC, or create it.
     *
     * Returns null when the request already references one, has no split sheet,
     * or carries no ISRC.
     */
    public function createOrLinkFor(Publishing $publishing, ?SplitSheet $sheet = null): ?PublishingTrack
    {
        if ($publishing->publishing_track_id) {
            return $publishing->publishingTrack;
        }

        // A record with no sheet can never appear in associatedTracks, so it would
        // be invisible to the feature it exists for. No sheet, no record.
        if (! $publishing->split_sheet_id) {
            Log::info('Publishing completed with no split sheet; no recording record created.', [
                'publishing_id' => $publishing->id,
            ]);

            return null;
        }

        $isrc = PublishingTrack::normalizeIsrc($publishing->isrc);

        // A blank identifier is never matched and never reserves the unique slot.
        if ($isrc === '') {
            Log::info('Publishing completed without an ISRC; no recording record created.', [
                'publishing_id' => $publishing->id,
            ]);

            return null;
        }

        $record = $this->findOrCreate($isrc, $publishing, $sheet);

        $publishing->forceFill(['publishing_track_id' => $record->id])->saveQuietly();

        return $record;
    }

    /**
     * Push an edited request's recording fields onto the record it links to.
     *
     * Admin edits propagate: the record is shared, and a correction made on one
     * request is a correction for every request using that recording. When the
     * ISRC itself changes, the request is re-pointed at whichever record owns the
     * new value rather than mutating this one out from under its other users.
     */
    public function syncFromRequest(Publishing $publishing): ?PublishingTrack
    {
        $record = $publishing->publishingTrack;

        if (! $record) {
            return null;
        }

        $isrc = PublishingTrack::normalizeIsrc($publishing->isrc);

        if ($isrc !== '' && $isrc !== $record->isrc) {
            $other = PublishingTrack::where('isrc', $isrc)->first();

            if ($other && (int) $other->id !== (int) $record->id) {
                $this->assertLinkable($other, $publishing);
                $publishing->forceFill(['publishing_track_id' => $other->id])->saveQuietly();
                $this->deleteIfUnused($record, (int) $publishing->id);

                return $other;
            }
        }

        // isrc is set here, not in attributesFrom() — correcting a mistyped
        // identifier is the whole point of the admin edit path.
        $record->fill($this->attributesFrom($publishing, $record->splitSheet)
            + ($isrc !== '' ? ['isrc' => $isrc] : []))->save();

        return $record;
    }

    /**
     * Recordings described against a sheet, for the Step 1 picker.
     *
     * Scoped to the SHEET owner's profile, exactly as TrackService::getTracksBySheet
     * is — so a member sees the sheet owner's recordings and never a third party's.
     */
    public function forSheet(int $sheetId, ?int $profileId = null)
    {
        // Primed by sheet id only; the profile scope is applied here so one
        // fetch serves every sheet regardless of who owns each one.
        if ($this->primed !== null && array_key_exists($sheetId, $this->primed)) {
            return $profileId
                ? $this->primed[$sheetId]->where('profileid', $profileId)->values()
                : $this->primed[$sheetId];
        }

        return PublishingTrack::query()
            ->with('splitSheet.members')
            ->where('split_sheet_id', $sheetId)
            ->when($profileId, fn ($q) => $q->where('profileid', $profileId))
            ->get();
    }

    /**
     * Load the records for many sheets in ONE query, for a listing that would
     * otherwise ask per sheet.
     *
     * Keyed by sheet id alone and unfiltered by profile: associatedTracks asks
     * for each SHEET OWNER's profile, which differs per sheet, so the scope is
     * applied when reading rather than when fetching.
     *
     * @var array<int, \Illuminate\Support\Collection>|null
     */
    private ?array $primed = null;

    /** @param array<int, int|string> $sheetIds */
    public function primeForSheets(array $sheetIds): void
    {
        $sheetIds = array_values(array_unique(array_map('intval', $sheetIds)));

        if ($sheetIds === []) {
            $this->primed = [];

            return;
        }

        $grouped = PublishingTrack::query()
            ->with('splitSheet.members')
            ->whereIn('split_sheet_id', $sheetIds)
            ->get()
            ->groupBy('split_sheet_id');

        $this->primed = [];
        foreach ($sheetIds as $id) {
            $this->primed[$id] = $grouped->get($id, collect());
        }
    }

    /** How many requests share a record — drives the admin edit warning. */
    public function sharedCount(?int $recordId): int
    {
        return $recordId
            ? Publishing::where('publishing_track_id', $recordId)->count()
            : 0;
    }

    /** Remove a record once no request references it. */
    public function deleteIfUnused(?PublishingTrack $record, ?int $exceptPublishingId = null): void
    {
        if (! $record) {
            return;
        }

        $stillUsed = Publishing::where('publishing_track_id', $record->id)
            ->when($exceptPublishingId, fn ($q) => $q->whereKeyNot($exceptPublishingId))
            ->exists();

        if (! $stillUsed) {
            $record->delete();
        }
    }

    /**
     * Two completions racing on one new ISRC both find nothing and both insert.
     * The unique index decides; the loser re-reads and links to the winner.
     */
    protected function findOrCreate(string $isrc, Publishing $publishing, ?SplitSheet $sheet): PublishingTrack
    {
        $existing = PublishingTrack::where('isrc', $isrc)->first();

        if ($existing) {
            $this->assertLinkable($existing, $publishing);

            return $existing;
        }

        try {
            return PublishingTrack::create($this->attributesFrom($publishing, $sheet) + [
                'isrc' => $isrc,
                'publishing_id' => $publishing->id,
                'profileid' => $publishing->profileid,
            ]);
        } catch (QueryException $e) {
            $winner = PublishingTrack::where('isrc', $isrc)->first();

            if (! $winner) {
                throw $e;
            }

            $this->assertLinkable($winner, $publishing);

            return $winner;
        }
    }

    /** @return array<string, mixed> */
    protected function attributesFrom(Publishing $publishing, ?SplitSheet $sheet): array
    {
        return [
            'split_sheet_id' => $sheet?->id ?? $publishing->split_sheet_id,
            'title' => $publishing->title,
            'other_title' => $publishing->other_title,
            'primaryartists' => $publishing->primaryartists ?? [],
            'instrumental' => (bool) $publishing->instrumental,
            'duration' => ((int) $publishing->duration_minute * 60) + (int) $publishing->duration_second,
            'genre' => $publishing->genre,
            'language' => $publishing->language,
            'iswc' => $publishing->iswc,
            'sample' => $publishing->sample,
        ];
    }

    /**
     * A record may be reused by its owner, or by anyone who may select the split
     * sheet it belongs to — the rule the sheet picker already applies. Anything
     * else is two profiles claiming one ISRC, which an admin must resolve.
     *
     * The user-facing message is generic: naming the other request would confirm
     * another account holds that identifier, and the project rule is that lock
     * messages never identify another request. The detail goes to the log.
     */
    protected function assertLinkable(PublishingTrack $record, Publishing $publishing): void
    {
        if ($this->isLinkable($record, (int) $publishing->profileid, $publishing->requestor?->user)) {
            return;
        }

        Log::warning('ISRC claimed by a second profile; publishing recording link refused.', [
            'isrc' => $record->isrc,
            'record_id' => $record->id,
            'record_profileid' => $record->profileid,
            'publishing_id' => $publishing->id,
            'publishing_profileid' => $publishing->profileid,
        ]);

        throw ValidationException::withMessages([
            'isrc' => [__('This recording identifier is not available. Contact support.')],
        ]);
    }

    /**
     * Whether a request owner may claim an existing recording: they own it, or
     * they may select the split sheet it belongs to. The single definition of
     * reuse, shared by completion-time linking (assertLinkable) and the admin
     * form's ISRC rule so the two never disagree.
     */
    public function isLinkable(PublishingTrack $record, int $ownerProfileId, ?User $ownerUser = null): bool
    {
        if ((int) $record->profileid === $ownerProfileId) {
            return true;
        }

        $sheet = $record->splitSheet;

        if (! $sheet || ! $ownerUser) {
            return false;
        }

        return $this->presenter->isSelectable($sheet, $ownerUser);
    }
}
