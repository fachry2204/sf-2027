<?php

namespace App\V2\Domains\Aggregator\Services;

use App\Models\User\User;
use App\V2\Domains\Aggregator\Models\Track;

use App\V2\Domains\Common\Exceptions\InvalidFileFormatException;
use App\V2\Domains\Aggregator\Exceptions\InvalidAudioBitDepthException;
use App\V2\Domains\Aggregator\Exceptions\ErrorCheckingMediaDurationException;
use App\V2\Domains\Aggregator\Exceptions\InvalidMediaDurationException;
use App\V2\Domains\Publishing\Services\SplitSheetPresenter;

use App\Services\FileService;

class TrackService
{
    public function __construct(private readonly SplitSheetPresenter $splitSheetPresenter)
    {
    }

    /**
     * Tracks the profile may reuse in the "existing track" picker, shaped as
     * TrackSummary[] for the React SPA.
     *
     * Scope: own profile (or an admin-supplied profile), tracks with an ISRC
     * that belong to at least one release. Search is server-side over title +
     * ISRC only; the response is bounded by $limit.
     */
    public function getAvailableTracks(
        User $user,
        ?string $search = null,
        int $limit = 200,
        ?int $profileId = null,
    ): array {
        $profileId = $profileId ?? $user->profile->id;

        $query = Track::query()
            ->where('profileid', $profileId)
            ->whereNotNull('isrc')
            ->whereHas('releases');

        if ($search !== null && trim($search) !== '') {
            // R3: escape % _ \ so the user's input is matched literally, not as LIKE wildcards.
            $escaped = addcslashes($search, '%_\\');
            $query->where(function ($q) use ($escaped) {
                $q->where('title', 'like', "%{$escaped}%")
                    ->orWhere('isrc', 'like', "%{$escaped}%");
            });
        }

        $tracks = $query->with('splitSheet.members')->limit($limit)->get();

        return $tracks
            ->map(fn(Track $track) => $this->serialize($track, $this->coverUrls($tracks), $user))
            ->values()
            ->all();
    }

    /**
     * Released releases grouped with their TrackSummary lists, for the publishing
     * catalog picker. Mirrors the frontend CatalogRelease shape.
     */
    public function getReleasedReleasesWithTracks(int $profileId, User $user): array
    {
        $rows = \DB::table('release_track')
            ->join('releases', 'releases.id', '=', 'release_track.release_id')
            ->where('releases.profileid', $profileId)
            ->where('releases.status', 'released')
            ->orderByDesc('releases.releaseddate')
            ->orderByDesc('releases.id')
            ->get([
                'releases.id as release_id',
                'releases.title as release_title',
                'release_track.track_id',
            ]);

        $trackIds = $rows->pluck('track_id')->unique()->filter()->all();
        $tracks = $trackIds
            ? Track::with('splitSheet.members')->whereIn('id', $trackIds)->get()->keyBy('id')
            : collect();
        $covers = $this->coverUrls($tracks);

        $grouped = [];
        foreach ($rows as $row) {
            $track = $tracks->get($row->track_id);
            if (!$track) {
                continue;
            }

            $releaseId = (int) $row->release_id;
            if (!isset($grouped[$releaseId])) {
                $grouped[$releaseId] = [
                    'id' => $releaseId,
                    'title' => $row->release_title,
                    'tracks' => [],
                ];
            }

            $grouped[$releaseId]['tracks'][] = $this->serialize($track, $covers, $user);
        }

        return array_values($grouped);
    }

    /**
     * Tracks using a split sheet, for the sheet's associatedTracks (A1).
     *
     * Reuses the same TrackSummary serializer as the available-tracks endpoint,
     * so the two never drift. Scoped to the sheet's own profile (R3) so a
     * member's view never leaks another profile's private tracks.
     */
    public function getTracksBySheet(int $sheetId, User $user, ?int $profileId = null): array
    {
        $query = Track::query()
            ->with('splitSheet.members')
            ->where('split_sheet_id', $sheetId);

        if ($profileId) {
            $query->where('profileid', $profileId);
        }

        $tracks = $query->get();

        return $tracks
            ->map(fn(Track $track) => $this->serialize($track, $this->coverUrls($tracks), $user))
            ->values()
            ->all();
    }

    /** The TrackSummary DTO the frontend type declares. */
    protected function serialize(Track $track, array $coverUrls, User $user): array
    {
        return [
            // Publishing's Step 1 picker merges these with PublishingTrack rows,
            // and the two tables number independently — so every entry carries
            // which kind it is. Additive: no existing field changes shape.
            'kind' => 'track',
            'id' => (int) $track->id,
            'title' => $track->title,
            'performer' => $this->performer($track),
            'genre' => $track->genre,
            'language' => $track->titlelang,            // TITLE lang, not lyric lang
            'isrc' => $track->isrc,
            'iswc' => $track->iswc,
            'instrumental' => (bool) $track->instrumental,
            'duration_minute' => (int) floor((int) $track->duration / 60),
            'duration_second' => (int) ((int) $track->duration % 60),
            'sample' => $track->sample,
            'songwriters' => $track->songwriters ?? [],
            'isInContract' => false,                        // publishing contract status — not wired yet
            'contractDetails' => null,
            // The track's sheet, same shape the sheet listing returns (minus its own
            // associatedTracks). Null when the track has no sheet.
            'splitSheet' => $track->splitSheet
                ? $this->splitSheetPresenter->present($track->splitSheet, $user)
                : null,
            'coverUrl' => $coverUrls[$track->id] ?? null,
        ];
    }

    /** Performer names from primaryartists, mirroring v1 get_tracks(). */
    protected function performer(Track $track): string
    {
        $names = [];

        foreach (($track->primaryartists ?? []) as $artist) {
            if (is_array($artist) && ! empty($artist['name'])) {
                $names[] = $artist['name'];
            }
        }

        return implode(', ', $names);
    }

    /**
     * Cover URLs for a set of tracks, keyed by track id — ONE pass over the
     * releases + ONE pass over the cover Files, instead of a query per track
     * (R1: kills the N+1 on a 200-track catalog).
     *
     * Only the latest RELEASED release per track counts (releaseddate, id
     * tiebreak); resolved through the legacy App\Models\Release so its appended
     * cover_url accessor (morph File → signed file.access route) applies.
     *
     * @param \Illuminate\Support\Collection<int, Track> $tracks
     * @return array<int, string|null>
     */
    protected function coverUrls($tracks): array
    {
        $trackIds = $tracks->pluck('id')->all();
        if (empty($trackIds)) {
            return [];
        }

        // Latest released release id per track, in ONE grouped query.
        $latestReleaseIds = \DB::table('release_track')
            ->join('releases', 'releases.id', '=', 'release_track.release_id')
            ->whereIn('release_track.track_id', $trackIds)
            ->where('releases.status', 'released')
            ->orderBy('releaseddate', 'desc')
            ->orderBy('releases.id', 'desc')
            ->get(['release_track.track_id', 'releases.id'])
            ->unique('track_id')
            ->pluck('id', 'track_id')
            ->all();

        if (empty($latestReleaseIds)) {
            return [];
        }

        // All cover Files for those releases, in ONE query.
        $covers = \App\Models\File::query()
            ->whereIn('owner_id', array_values($latestReleaseIds))
            ->where('owner_type', \App\Models\Release::class)
            ->where('type', 'cover')
            ->get()
            ->keyBy('owner_id');

        $urls = [];
        foreach ($latestReleaseIds as $trackId => $releaseId) {
            $cover = $covers->get($releaseId);
            $urls[$trackId] = $cover?->url;   // File::getUrlAttribute → signed file.access route
        }

        return $urls;
    }

    public function trackChunkStore(array $data): void
    {
        FileService::chunkStore($data['chunk'], $data['index'], $data['filename']);
    }

    public function trackChunkMerge(array $data)
    {
        // Merge chunks
        $filepath = FileService::chunkMerge($data['filename'], $data['totalchunks'], $data['hash']);

        // Validation using getID3
        $getID3 = new \getID3();
        $getID3->setOption(array('encoding' => 'UTF-8'));
        $fileInfo = $getID3->analyze($filepath);

        // Check file format (wav or flac)
        $allowedFormats = ['wav', 'flac'];
        $format = strtolower($fileInfo['fileformat'] ?? '');
        if (!in_array($format, $allowedFormats)) {
            throw new InvalidFileFormatException($fileInfo['fileformat'] ?? __('unknown'), $allowedFormats);
        }

        // Check bits per sample (16 or 24)
        $allowedBitDepths = [16, 24];
        $bitDepth = $fileInfo['audio']['bits_per_sample'] ?? null;
        if (!in_array($bitDepth, $allowedBitDepths)) {
            throw new InvalidAudioBitDepthException($bitDepth, $allowedBitDepths);
        }

        // Check duration
        if (!isset($fileInfo['playtime_seconds'])) {
            throw new ErrorCheckingMediaDurationException;
        }

        // Check duration if type is trimmed
        if ($data['type'] == 'trimmed' && floor($fileInfo['playtime_seconds']) > 60) {
            throw new InvalidMediaDurationException($fileInfo['playtime_seconds'], 60);
        }

        return true;
    }
}