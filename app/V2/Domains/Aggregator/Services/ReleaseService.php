<?php

namespace App\V2\Domains\Aggregator\Services;

use App\V2\Domains\Common\Services\SpotifyArtistService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

use App\V2\Domains\Aggregator\Models\Release;
use App\V2\Domains\Aggregator\Models\Track;
use App\V2\Domains\Aggregator\Requests\ReleaseRequest;
use App\V2\Domains\Publishing\Services\SplitSheetService;
use App\V2\Domains\Publishing\Services\SubjectResolver;

use App\V2\Domains\Aggregator\Exceptions\ErrorMediaUploadException;

use App\V2\Domains\Aggregator\Enums\ReleaseStatus;
use App\V2\Domains\Aggregator\Exceptions\InvalidReleaseStatusTransitionException;

/**
 * v1 dependencies
 */
use App\Services\FileService;
use App\Models\Track as TrackV1;
use App\Models\File as FileModel;
use App\Models\ReleaseHistory;
use App\Models\User\User;
use App\Notifications\Admin\Release\Submission as AdminReleaseSubmission;
use App\Notifications\Customer\Release\Submitted as CustomerReleaseSubmitted;
use Illuminate\Support\Facades\Notification;

class ReleaseService
{
    public function __construct(
        private readonly SplitSheetService $splitSheetService,
        private readonly SubjectResolver $subjects,
    ) {
    }

    /* ------------------------------------------------------------------ */
    /* Serialization                                                       */
    /*                                                                     */
    /* The form bootstrap (getForm/capabilities/options/currentUser) now    */
    /* lives in ReleaseFormService.                                        */
    /* ------------------------------------------------------------------ */

    public function serializeRelease(Release $release): array
    {
        // G2: eager-load each track's sheet + members so serializing an album
        // does not fire one query per track.
        $release->load('tracks.splitSheet.members');

        return [
            'id' => $release->id,
            'type' => $release->type,
            'title' => $release->title,
            'titlelang' => $release->titlelang ?? 'id',
            'recordlabel' => $release->recordlabel ?? '',
            'version' => $release->version,
            'genre' => $release->genre,
            'subgenre' => $release->subgenre,
            'upc' => $release->upc ?? '',
            'primaryartists' => $this->normalizeArtists($release->primaryartists ?? []),
            'tracks' => $release->tracks->map(function ($t) {
                // pivot->is_existing tells whether this release's copy of the
                // track came from the "use existing track" picker (attached).
                $isExisting = (bool) ($t->pivot->is_existing ?? false);
                return $this->serializeTrack($t, $isExisting);
            })->all(),
            'released' => (bool) $release->released,
            'releaseddate' => $release->releaseddate?->format('Y-m-d') ?? '',
            'releaseon' => $release->releaseon?->format('Y-m-d') ?? '',
            'tiktok_ytmusic_rerelease_date' => $release->tiktok_ytmusic_rerelease_date ?? '',
            'cover' => $this->serializeFile($release->cover),
            'ipl' => $this->serializeFile($release->ipl),
            'profileid' => $release->profileid,
            'aggregator' => $release->aggregator ?? '',
            'status' => $release->status ?? 'draft',
        ];
    }

    public function serializeTrack(Track $track, bool $isExisting = false): array
    {
        return [
            'id' => $track->id,
            'isExisting' => $isExisting,
            'existingTrackId' => $isExisting ? (int) $track->id : null,
            'title' => $track->title,
            'titlelang' => $track->titlelang,
            'version' => $track->version,
            'genre' => $track->genre,
            'subgenre' => $track->subgenre,
            'primaryartists' => $this->normalizeArtists($track->primaryartists ?? []),
            'featuredartists' => $this->normalizeArtists($track->featuredartists ?? []),
            'contributors' => $track->contributors ?? [],
            'productions' => $track->productions ?? [],
            // G2: prefer the eager-loaded sheet (form path); fall back to a
            // lookup when the relation is not loaded (e.g. submit).
            'songwriters' => $track->relationLoaded('splitSheet')
                ? ($track->splitSheet?->members->map(
                    fn($m) => $this->splitSheetService->memberToSongwriter($m)
                )->values()->all() ?? [])
                : $this->splitSheetService->rosterForTrack($track),
            'instrumental' => (bool) $track->instrumental,
            'lyrics' => $track->lyrics ?? '',
            'lyriclang' => $track->lyriclang ?? 'id',
            'explicit' => $track->explicit ?? 'non-explicit',
            'isrc' => $track->isrc ?? '',
            'iswc' => $track->iswc ?? '',
            'duration' => (int) $track->duration,
            'splitSheetId' => $track->split_sheet_id ?? null,
            'fullAudio' => $this->serializeFile($track->fullFile()) + ['duration' => (int) $track->duration],
            'trimmedAudio' => $this->serializeFile($track->trimmedFile()) + ['duration' => 0],
        ];
    }

    protected function serializeFile(?FileModel $file): array
    {
        return $file
            ? ['name' => $file->original_name, 'size' => (int) $file->size, 'url' => $file->url]
            : ['name' => '', 'size' => 0, 'url' => ''];
    }

    /**
     * Normalize a persisted artist array so the client's `Artist` type (name,
     * social, spotify are all strings) holds. Legacy rows store null for missing
     * links, which the React form feeds straight into `.trim()`.
     */
    protected function normalizeArtists(?array $artists): array
    {
        $normalized = [];
        foreach ($artists ?? [] as $artist) {
            if (!is_array($artist)) {
                continue;
            }
            $normalized[] = [
                'name' => (string) ($artist['name'] ?? ''),
                'social' => (string) ($artist['social'] ?? ''),
                'spotify' => (string) ($artist['spotify'] ?? ''),
                'spotify_id' => SpotifyArtistService::artistId($artist['spotify'] ?? null) ?? '',
            ];
        }
        return $normalized;
    }

    /**
     * Persist a release and its tracks (as real track rows + release_track
     * pivot, NOT a JSON blob). Tracks may come in via tracks (decoded by
     * the request) or as a nested array.
     */
    public function store(Release $release, int $profileid, string $status, array $data): Release
    {
        return DB::transaction(function () use ($release, $profileid, $status, $data) {
            // Release metadata
            $release->profileid         = $profileid;
            $release->status            = $status;
            if (array_key_exists('aggregator', $data)) {
                $release->aggregator    = $data['aggregator'];
            }
            $release->released          = ($data['released'] ?? '0') == '1' ? 1 : 0;
            $release->type              = ($data['type'] ?? 'album') === 'single' ? 'single' : 'album';
            $release->primaryartists    = SpotifyArtistService::withIds($data['primaryartists'] ?? []);
            $release->tracknum          = count($data['tracks'] ?? []);

            // Bulk set scalar fields (nullable normalization for 0/'')
            foreach (['title', 'titlelang', 'recordlabel', 'version', 'genre', 'subgenre', 'releaseddate', 'releaseon', 'upc', 'tiktok_ytmusic_rerelease_date'] as $key) {
                $val = $data[$key] ?? null;
                if (in_array($key, ['genre', 'subgenre', 'version'], true) && ($val === 0 || $val === '0' || $val === '')) {
                    $val = null;
                }
                $release->{$key} = $val;
            }

            // Save release
            $release->save();

            // Cover / IPL three-state sync (store / no-op / delete).
            $this->syncReleaseFile($release, $data['cover'] ?? null, $data['cover_url'] ?? '', 'cover');

            // Preserve v1 behaviour: an original version never keeps an IPL.
            if ((int) ($data['version'] ?? 0) === 1) {
                $release->ipl?->delete();
            } else {
                $this->syncReleaseFile($release, $data['ipl'] ?? null, $data['ipl_url'] ?? '', 'ipl');
            }

            // Persist tracks as real rows
            $tracks = $data['tracks'] ?? [];
            $sync = [];

            // Detach removed tracks (safe when the relation loads)
            $release->load('tracks');

            // Detect removed tracks (v1 pattern): any currently-attached track
            // whose id is absent from the payload gets detached (and deleted if
            // orphaned — no other release references it).
            $currentTrackIds    = $release->tracks->pluck('id')->all();
            $newTrackIds        = collect($tracks)->pluck('id')->filter()->all();
            $removedTrackIds    = array_diff($currentTrackIds, $newTrackIds);

            foreach ($removedTrackIds as $trackId) {
                $pivot = $release->tracks->firstWhere('id', (int) $trackId)?->pivot;
                $removedSheetId = $release->tracks->firstWhere('id', (int) $trackId)?->split_sheet_id;
                $release->tracks()->detach($trackId);

                // A row attached from the "use existing track" picker is a shared
                // catalog entity — removing it from THIS release must not delete
                // the source row. Only truly orphaned, newly-created rows are
                // cleaned up (v1 semantics).
                if ($pivot && (bool) ($pivot->is_existing ?? false)) {
                    continue;
                }

                $track = $release->tracks->firstWhere('id', (int) $trackId);
                if ($track && $track->releases()->count() === 0) {
                    $track->delete();
                }

                // G3: orphan split-sheet cleanup — if the removed track was the
                // last reference to an OPEN or READY sheet (and no publishing
                // still references it), delete the sheet (members cascade). An
                // established sheet is a signed record and is never auto-removed.
                if ($removedSheetId) {
                    $sheet = \App\V2\Domains\Publishing\Models\SplitSheet::find($removedSheetId);
                    if (
                        $sheet
                        && in_array($sheet->state, ['open', 'ready'], true)
                        && Track::where('split_sheet_id', $sheet->id)->doesntExist()
                        && \App\Models\Publishing\Publishing::where('split_sheet_id', $sheet->id)->doesntExist()
                    ) {
                        $sheet->delete();
                    }
                }
            }

            // R2: resolve the visible sheet ids ONCE, not per track. The subject
            // is the release's owner, not the caller — staff edit the customer's
            // release, and its split sheets belong to that customer.
            $visibleSheetIds = $this->splitSheetService->visibleSheetIdsFor(
                $this->subjects->forProfile($profileid),
            );

            foreach ($tracks as $index => $inputTrack) {
                if (!is_array($inputTrack)) {
                    continue;
                }

                // "Use existing track": attach the catalog row directly — no new
                // row, no metadata copy. The pivot carries the linkage + order.
                $isExisting = (bool) ($inputTrack['isExisting'] ?? false);
                if ($isExisting) {
                    $existingId = (int) ($inputTrack['existingTrackId'] ?? 0);
                    $existingTrack = Track::query()
                        ->where('id', $existingId)
                        ->where('profileid', $profileid)   // same-profile scope, matches the picker
                        ->first();

                    if (!$existingTrack) {
                        throw ValidationException::withMessages([
                            "tracks.{$index}.existingTrackId" => [__('The selected existing track is not available.')],
                        ]);
                    }

                    $sync[$existingTrack->id] = [
                        'track_order' => $inputTrack['order'] ?? $index,
                        'is_existing' => true,
                    ];
                    continue;
                }

                $track = null;

                // The payload is the source of truth. An id means "update that
                // exact row" (it must belong to THIS release); no id means
                // "always create new". Position is used ONLY for track_order.
                $trackId = $inputTrack['id'] ?? null;
                if ($trackId) {
                    $track = $release->tracks->firstWhere('id', (int) $trackId);
                    if (!$track) {
                        // Client sent an id that isn't on this release — reject,
                        // don't silently create. Prevents cross-release writes.
                        throw ValidationException::withMessages([
                            "tracks.{$index}.id" => [__('Track does not belong to this release.')],
                        ]);
                    }
                }

                if (!$track) {
                    $track = new Track;
                }

                // O2: a submitted split_sheet_id must belong to a sheet the
                // caller can see (creator OR member). Unknown/unowned ids are
                // rejected, not silently stored.
                if (
                    !empty($inputTrack['split_sheet_id'])
                    && !in_array((int) $inputTrack['split_sheet_id'], $visibleSheetIds, true)
                ) {
                    throw ValidationException::withMessages([
                        "tracks.{$index}.split_sheet_id" => [__('The selected split sheet is not available.')],
                    ]);
                }


                // Fill track metadata
                $track->profileid = $profileid;
                foreach (['title', 'titlelang', 'version', 'genre', 'subgenre', 'instrumental', 'lyrics', 'lyriclang', 'explicit', 'isrc', 'iswc', 'duration', 'split_sheet_id'] as $key) {
                    $val = $inputTrack[$key] ?? null;
                    if (in_array($key, ['genre', 'subgenre', 'version'], true) && ($val === 0 || $val === '0' || $val === '')) {
                        $val = null;
                    }
                    $track->{$key} = $val;
                }

                // New uploads send the real full-file duration under fullAudio.duration
                // while the top-level duration is still 0. Store the real value so the
                // track's duration column reflects the full audio, not the placeholder.
                $fullAudioDuration = data_get($inputTrack, 'fullAudio.duration');
                if (empty($track->duration) && !empty($fullAudioDuration)) {
                    $track->duration = (int) $fullAudioDuration;
                }

                foreach (['primaryartists', 'featuredartists'] as $key) {
                    $track->{$key} = SpotifyArtistService::withIds(array_values(array_filter($inputTrack[$key] ?? [], fn($v) => is_array($v))));
                }

                foreach (['contributors', 'productions'] as $key) {
                    $track->{$key} = array_values(array_filter($inputTrack[$key] ?? [], fn($v) => is_array($v) && !empty($v['name'])));
                }

                // Save track
                $track->save();

                // Upload track file (full/trimmed) — three-state sync.
                $this->syncTrackFile($track, $inputTrack['fullAudio'] ?? [], 'full');
                $this->syncTrackFile($track, $inputTrack['trimmedAudio'] ?? [], 'trimmed');

                // The roster becomes the track's split sheet (create or sync).
                // Always call when a sheet is linked so clearing the roster also
                // clears the sheet's members; the service guards empty create.
                if (!empty($inputTrack['songwriters']) || $track->split_sheet_id) {
                    $this->splitSheetService->syncTrackSheet($track, $inputTrack['songwriters'] ?? []);
                }

                $sync[$track->id] = [
                    'track_order' => $inputTrack['order'] ?? $index,
                    'is_existing' => false,
                ];
            }

            $release->tracks()->sync($sync);

            if ($release->type === 'single' && $release->tracks()->count() > 1) {
                $release->type = 'album';
                $release->save();
            }

            return $release;
        });
    }

    /**
     * Submit: validate what is PERSISTED against the strict tier, then move to
     * the next status — pending for a fresh draft, revision for a rejected
     * release being resubmitted. Mirrors the legacy submit lifecycle.
     *
     * @throws ValidationException
     */
    public function submit(Release $release): Release
    {
        $release->load('tracks');

        $targetStatus = $release->status === ReleaseStatus::Draft->value
            ? ReleaseStatus::Pending
            : ReleaseStatus::Revision;

        $this->assertCanTransition($release, $targetStatus);

        $data = $release->toArray();
        $data['cover_url'] = $release->cover?->url ?? null;
        $data['ipl_url'] = $release->ipl?->url ?? null;
        $data['tracks'] = $release->tracks->map(function ($track) {
            $item = $track->toArray();
            $item['isExisting'] = (bool) ($track->pivot->is_existing ?? false);
            $item['existingTrackId'] = $item['isExisting'] ? (int) $track->id : null;
            // The split sheet is the roster source of truth; never read the legacy
            // tracks.songwriters JSON column (see 2026-08-18 track-creates-split-sheet).
            $item['songwriters'] = $this->splitSheetService->rosterForTrack($track);
            $item['fullAudio'] = ['url' => $track->fullFile()?->url ?? '', 'temp' => ''];
            $item['trimmedAudio'] = ['url' => $track->trimmedFile()?->url ?? '', 'temp' => ''];
            return $item;
        })->all();

        $request = new ReleaseRequest;
        $request->configure($targetStatus->value, $release->type === 'single'); // submit always validates strict
        $request->merge(['tracks' => $data['tracks'] ?? []]);

        $validator = Validator::make(
            $data,
            $request->rules(),
            $request->messages(),
            $request->attributes()
        );

        // Attach the FormRequest's cross-field `after()` checks.
        foreach ($request->after() as $after) {
            $validator->after($after);
        }

        if ($validator->fails()) {
            throw ValidationException::withMessages($validator->errors()->toArray());
        }

        DB::transaction(function () use ($release, $targetStatus) {
            $this->recordHistory($release, 'submit', 'Release submitted by user', 'waiting');

            $release->status = $targetStatus->value;
            $release->delete_by = null;
            $release->reason = null;
            $release->save();
        });

        $this->notifySubmitted($release);

        return $release;
    }

    protected function notifySubmitted(Release $release): void
    {
        $releaseV1 = \App\Models\Release::find($release->id);

        Notification::send(
            User::getByNotificationCategory('aggregator'),
            new AdminReleaseSubmission($releaseV1)
        );

        Notification::send(current_user(), new CustomerReleaseSubmitted($releaseV1));
    }

    public function destroy(Release $release): void
    {
        DB::transaction(function () use ($release) {
            $release->tracks()->detach();
            $release->delete();
        });
    }

    /* ------------------------------------------------------------------ */
    /* Show / serialization                                                */
    /* ------------------------------------------------------------------ */

    /**
     * Read-only release detail for the customer show page.
     */
    public function show(Release $release): array
    {
        return [
            'success' => true,
            'release' => $this->serializeReleaseDetail($release),
        ];
    }

    public function serializeReleaseDetail(Release $release): array
    {
        $release->loadMissing(['tracks.splitSheet.members', 'histories.user']);

        return $this->serializeRelease($release) + [
            'reason' => $release->reason ?? null,
            'previous_rejected_status' => $release->previous_rejected_status ?? null,
            'delete_by' => $release->delete_by?->format('Y-m-d'),
            'verified_at' => $release->verified_at?->format('Y-m-d H:i:s'),
            'contract_expired_at' => $release->contract_expired_at?->format('Y-m-d'),
            'histories' => $release->histories->map(fn ($history) => [
                'action' => $history->action,
                'message' => $history->message,
                'type' => $history->type,
                'created_at' => $history->created_at?->format('Y-m-d H:i:s'),
                'user' => $history->user?->full_name ?? null,
            ])->values()->all(),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Admin lifecycle actions                                             */
    /* ------------------------------------------------------------------ */

    public function adminReview(Release $release, ?string $aggregator): Release
    {
        $this->assertCanTransition($release, ReleaseStatus::Review);

        return DB::transaction(function () use ($release, $aggregator) {
            $this->recordHistory($release, 'adminReview', 'Release reviewed by admin', 'waiting');

            $release->status = ReleaseStatus::Review->value;
            $release->aggregator = $aggregator;
            $release->delete_by = null;
            $release->reason = null;
            $release->save();

            return $release;
        });
    }

    public function adminUpload(Release $release): Release
    {
        $this->assertCanTransition($release, ReleaseStatus::Uploading);

        return DB::transaction(function () use ($release) {
            $this->recordHistory($release, 'adminUpload', 'Release uploaded by admin', 'waiting');

            $release->status = ReleaseStatus::Uploading->value;
            $release->delete_by = null;
            $release->save();

            return $release;
        });
    }

    public function adminApprove(Release $release, array $data): Release
    {
        $this->assertCanTransition($release, ReleaseStatus::Released);

        return DB::transaction(function () use ($release, $data) {
            $this->recordHistory($release, 'adminApprove', 'Release approved by admin', 'accepted');

            $release->status = ReleaseStatus::Released->value;
            $release->upc = $data['upc'];
            $release->verified_at = now();
            $release->contract_expired_at = now()->addYears(5);
            $release->contract_auto_renew = true;
            $release->delete_by = null;
            $release->reason = null;
            $release->save();

            foreach ($release->tracks as $track) {
                if (isset($data['isrc'][$track->id])) {
                    $track->isrc = $data['isrc'][$track->id];
                    $track->save();
                }

                $this->splitSheetService->markTrackSheetReady($track);
            }

            return $release;
        });
    }

    public function adminReject(Release $release, ?string $reason): Release
    {
        $this->assertCanTransition($release, ReleaseStatus::Rejected);

        return DB::transaction(function () use ($release, $reason) {
            $this->recordHistory($release, 'adminReject', 'Release rejected by admin: ' . $reason, 'rejected');

            // Store last release status if previously not under revision
            if($release->status !== ReleaseStatus::Revision->value) {
                $release->previous_rejected_status = $release->status;
            }

            $release->status = ReleaseStatus::Rejected->value;
            $release->reason = $reason;
            $release->delete_by = now()->addDays(5);
            $release->save();

            return $release;
        });
    }

    public function adminAcceptRevision(Release $release): Release
    {
        $previous = ReleaseStatus::tryFrom((string) $release->previous_rejected_status);

        if (! $previous) {
            throw new InvalidReleaseStatusTransitionException(
                (string) $release->status,
                (string) ($release->previous_rejected_status ?? 'unknown')
            );
        }

        $this->assertCanTransition($release, $previous);

        return DB::transaction(function () use ($release, $previous) {
            $this->recordHistory($release, 'adminAcceptRevision', 'Revision accepted by admin', 'waiting');

            $release->status = $previous->value;
            $release->previous_rejected_status = null;
            $release->delete_by = null;
            $release->reason = null;
            $release->save();

            return $release;
        });
    }

    /* ------------------------------------------------------------------ */
    /* Status machine helpers                                              */
    /* ------------------------------------------------------------------ */

    protected function assertCanTransition(Release $release, ReleaseStatus $target): void
    {
        $current = ReleaseStatus::tryFrom((string) $release->status);

        if (! $current || ! $current->canTransitionTo($target)) {
            throw new InvalidReleaseStatusTransitionException(
                (string) $release->status,
                $target->value
            );
        }
    }

    protected function recordHistory(Release $release, string $action, string $message, string $type): void
    {
        ReleaseHistory::create([
            'release_id' => $release->id,
            'action' => $action,
            'message' => $message,
            'type' => $type,
            'user_id' => current_user()->id,
        ]);
    }

    /**
     * Validate an uploaded cover file: must be a valid JPEG, exactly 3000x3000.
     * Errors are added directly to the validator (the request's after() hook).
     */
    public function coverErrors(string $path, \Illuminate\Validation\Validator $validator): void
    {
        $imageInfo = @getimagesize($path);
        if ($imageInfo === false) {
            $validator->errors()->add('cover', __('Cover art must be a valid image file.'));
            return;
        }

        [$width, $height] = $imageInfo;
        $mime = $imageInfo['mime'] ?? '';
        if ($mime !== 'image/jpeg') {
            $validator->errors()->add('cover', __('Cover art must be a .jpg or .jpeg file.'));
        } elseif ($width !== 3000 || $height !== 3000) {
            $validator->errors()->add('cover', __('Cover art must be exactly 3000x3000 pixels.'));
        }
    }

    /**
     * Validate a track's merged temp audio files with getID3: must be wav/flac,
     * 16/24-bit, and the trimmed (TikTok ref) must be at most 59 seconds.
     * Errors are added to the validator keyed tracks.{index}.*.
     */
    public function audioErrors(array $track, \Illuminate\Validation\Validator $validator, int $index): void
    {
        $fullPath = storage_path('app/temp/' . basename($track['fullAudio']['temp'] ?? ''));
        if (file_exists($fullPath)) {
            $fullInfo = $this->audioInfo($fullPath);
            if ($fullInfo === null) {
                $validator->errors()->add("tracks.{$index}.fullAudio", __('Unable to read the full audio file. Please re-upload.'));
            } else {
                $this->audioFormatErrors($validator, $fullInfo, "tracks.{$index}.fullAudio");
            }
        }

        $trimPath = storage_path('app/temp/' . basename($track['trimmedAudio']['temp'] ?? ''));
        if (file_exists($trimPath)) {
            $trimInfo = $this->audioInfo($trimPath);
            if ($trimInfo === null) {
                $validator->errors()->add("tracks.{$index}.trimmedAudio", __('Unable to read the TikTok reference audio file. Please re-upload.'));
            } else {
                $this->audioFormatErrors($validator, $trimInfo, "tracks.{$index}.trimmedAudio");
                if ((float) ($trimInfo['playtime_seconds'] ?? 0) > 59) {
                    $validator->errors()->add("tracks.{$index}.trimmedAudio", __('The TikTok reference must be at most 59 seconds.'));
                }
            }
        }
    }

    /** @return array<string,mixed>|null */
    protected function audioInfo(string $path): ?array
    {
        try {
            $getID3 = new \getID3();
            $getID3->setOption(['encoding' => 'UTF-8']);
            $info = $getID3->analyze($path);
            return is_array($info) ? $info : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    protected function audioFormatErrors(\Illuminate\Validation\Validator $validator, array $info, string $field): void
    {
        $format = strtolower((string) ($info['fileformat'] ?? ''));
        if (!in_array($format, ['wav', 'flac'], true)) {
            $validator->errors()->add($field, __('Audio must be a .wav or .flac file.'));
            return;
        }
        $bitDepth = $info['audio']['bits_per_sample'] ?? null;
        if ($bitDepth !== null && !in_array((int) $bitDepth, [16, 24], true)) {
            $validator->errors()->add($field, __('Audio bit depth must be 16 or 24.'));
        }
    }

    protected function syncReleaseFile(Release $release, $file, string $url, string $type): void
    {
        // The File owner must be the v1 Release model so `owner_type` stays
        // `App\Models\Release` — the same value the accessors and v1 both read.
        $releaseV1 = \App\Models\Release::find($release->id);

        if ($file instanceof UploadedFile) {
            $dir = $type === 'cover' ? 'covers' : 'ipls';
            FileService::store($file, $releaseV1, $releaseV1->profile, $type, $dir);

            if ($type === 'cover') {
                FileService::store($file, $releaseV1, $releaseV1->profile, 'thumbnail', 'thumbnails');
            }
            return;
        }

        // No new file: an empty persisted url is the delete signal, otherwise no-op.
        if ($url !== '') {
            return;
        }

        if ($type === 'cover') {
            $release->cover?->delete();
            $release->thumbnail?->delete();
        } else {
            $release->ipl?->delete();
        }
    }

    protected function syncTrackFile(Track $track, array $audio, string $type): void
    {
        $temp = (string) ($audio['temp'] ?? '');
        $url = (string) ($audio['url'] ?? '');
        $name = (string) ($audio['name'] ?? '');

        if ($temp !== '') {
            $this->uploadTrackFile($track, $name, $temp, $type);
            return;
        }

        if ($url === '') {
            $file = $type === 'full' ? $track->fullFile() : $track->trimmedFile();
            $file?->delete();
        }
        // url present, no temp → no-op (existing file kept)
    }

    protected function uploadTrackFile(Track $track, string $fileName, string $tempFileName, string $type): void
    {
        $tempFileName = basename($tempFileName); // prevent `../` escaping the temp dir

        $path = storage_path('app' . DIRECTORY_SEPARATOR . 'temp' . DIRECTORY_SEPARATOR . $tempFileName);

        // Create uploaded file
        $uploadedFile = new UploadedFile(
            $path,
            $fileName,
            null,
            null,
            true
        );

        // Use v1 to establish file relation AND profile (the v2 Track has no
        // profile() relation, so $track->profile would be null).
        $trackV1 = TrackV1::find($track->id);

        // Store file
        FileService::store($uploadedFile, $trackV1, $trackV1->profile, $type, 'tracks');
    }
}
