import type { PublishingRecord } from '../shared/api/publishingApi';
import type { PublishingStatusValue, Songwriter, TrackSummary } from '../shared/types/common';
import { emptyMetadata, type PublishingFormData } from './types/publishing';

/**
 * Keep a songwriter id only when it is a real database id. Drafts saved before the
 * browser stopped inventing ids still hold `sw-…` values, which Submit rejects
 * (`songwriters.*.id` must be an integer).
 */
const withoutClientId = ({ id, ...rest }: Songwriter): Songwriter =>
  id && /^\d+$/.test(id) ? { id, ...rest } : rest;

/** Map a persisted publishing request back onto form state, for edit mode. */
export function hydrateFormData(p: PublishingRecord): PublishingFormData {
  const dataSource: PublishingFormData['dataSource'] =
    p.source ??
    (p.release_id != null ? 'existing_release'
      : p.split_sheet_id != null ? 'established_split'
        : 'manual_entry');

  return {
    dataSource,
    releaseId: p.release_id,
    trackId: p.track_id,
    publishingTrackId: p.publishing_track_id ?? null,
    splitSheetId: p.split_sheet_id,
    metadata: {
      title: p.title ?? '',
      other_title: p.other_title ?? '',
      performer: p.performer ?? '',
      primaryartists: p.primaryartists ?? [],
      instrumental: p.instrumental ?? false,
      duration_minute: p.duration_minute ?? 0,
      duration_second: p.duration_second ?? 0,
      genre: p.genre,
      language: p.language ?? 'id',
      isrc: p.isrc ?? '',
      iswc: p.iswc ?? '',
      sample: p.sample ?? '',
    },
    songwriters: (p.songwriters ?? []).map(withoutClientId),
    note: p.note ?? '',
    acceptTerms: Boolean(p.accept_terms),
    // Read back from the server. Hardcoding null here meant an admin editing a
    // request reassigned it to whatever the picker happened to default to.
    profileId: p.profileid ?? null,
    status: (p.status as PublishingStatusValue) ?? 'draft',
    roundInFlight: p.round_in_flight ?? false,
  };
}

export function initialFormData(): PublishingFormData {
  return {
    dataSource: 'existing_release',
    releaseId: null,
    trackId: null,
    publishingTrackId: null,
    splitSheetId: null,
    metadata: emptyMetadata(),
    songwriters: [],
    note: '',
    acceptTerms: false,
    profileId: null,
    status: 'draft',
    roundInFlight: false,
  };
}

/**
 * Copy a catalog track's details onto the form.
 *
 * The roster MERGES rather than clears: row 0 (the account holder) survives and
 * the track's credits are appended with blank contacts and zero shares. Release
 * tracks persist only name and role, and a credit list is not a split sheet —
 * inheriting shares nobody agreed would be wrong. Mirrors selectTrack() in
 * customer/publishing/create.blade.php.
 */
/** Catalog TrackSummary → the editable publishing metadata shape. */
export function trackMetadata(track: TrackSummary) {
  return {
    title: track.title ?? '',
    other_title: '',
    performer: track.performer ?? '',
    primaryartists: [],
    instrumental: track.instrumental ?? false,
    duration_minute: track.duration_minute ?? 0,
    duration_second: track.duration_second ?? 0,
    genre: track.genre ?? null,
    language: track.language ?? 'id',
    isrc: track.isrc ?? '',
    iswc: track.iswc ?? '',
    sample: track.sample ?? '',
  };
}

export function applyTrack(
  track: TrackSummary,
  existing: Songwriter[],
): Partial<PublishingFormData> {
  const owner = existing.slice(0, 1);
  const fromTrack: Songwriter[] = (track.songwriters ?? []).map((w) => ({
    name: w.name,
    role: w.role ?? 'author',
    share: 0,
    email: '',
    ktp_num: '',
    phone: '',
    publisher: 'Soundfresh',
    lmk: '',
  }));

  return {
    trackId: track.id,
    splitSheetId: null,
    metadata: trackMetadata(track),
    songwriters: fromTrack.length > 0 ? [...owner, ...fromTrack] : existing,
  };
}
