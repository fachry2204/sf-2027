import { ORIGINAL_VERSION_ID, type ReleaseData, type Track } from './types/release';
import type { AudioFileValue, FileValue, TrackSummary } from '../shared/types/common';

/** Map a catalog row to the track fields a release stores for an attached existing track. */
export const existingTrackFromSummary = (t: TrackSummary): Partial<Track> => ({
  isExisting: true,
  existingTrackId: t.id,
  title: t.title,
  // For display only: the server attaches the catalogue row by id and copies nothing from here.
  titlelang: t.language || 'id',
  genre: t.genre || null,
  isrc: t.isrc ?? '',
  iswc: t.iswc ?? '',
  instrumental: Boolean(t.instrumental),
  songwriters: t.songwriters ?? [],
  duration: (t.duration_minute ?? 0) * 60 + (t.duration_second ?? 0),
  primaryartists: t.performer
    ? t.performer.split(', ').filter(Boolean).map((name) => ({ id: generateId(), name, social: '', spotify: '' }))
    : [],
});

export const generateId = () => Math.random().toString(36).substring(2, 11);

export const getMinReleaseDate = () => {
  const date = new Date();
  date.setDate(date.getDate() + 14);
  return date.toISOString().split('T')[0];
};

export const getPreReleaseMinDate = (releaseDate: string) => {
  if (!releaseDate) return '';
  const date = new Date(releaseDate);
  date.setUTCDate(date.getUTCDate() - 7);
  return date.toISOString().split('T')[0];
};

export const getPreReleaseMaxDate = (releaseDate: string) => {
  if (!releaseDate) return '';
  const date = new Date(releaseDate);
  date.setUTCDate(date.getUTCDate() - 1);
  return date.toISOString().split('T')[0];
};

export const createEmptyTrack = (): Track => ({
  uid: generateId(),
  id: null,
  isExisting: false,

  title: '',
  titlelang: 'id',
  version: ORIGINAL_VERSION_ID,
  genre: null,
  subgenre: null,

  primaryartists: [],
  featuredartists: [],
  contributors: [],
  productions: [],
  songwriters: [],
  // Client-only until a backend column exists (B3).
  splitSheetId: null,

  instrumental: false,
  lyrics: '',
  lyriclang: 'id',
  explicit: 'non-explicit',

  isrc: '',
  iswc: '',
  duration: 0,

  fullAudio: { file: null, name: '', size: 0, url: '', temp: '', duration: 0 },
  trimmedAudio: { file: null, name: '', size: 0, url: '', temp: '', duration: 0 },
});

/** True while nothing has been entered, so the placeholder can be dropped without losing work. */
export const isUntouchedTrack = (track: Track): boolean =>
  JSON.stringify({ ...track, uid: '' }) === JSON.stringify({ ...createEmptyTrack(), uid: '' });

export const createEmptyRelease = (): ReleaseData => ({
  type: 'single',

  title: '',
  titlelang: 'id',
  recordlabel: '',
  version: ORIGINAL_VERSION_ID,
  genre: null,
  subgenre: null,
  upc: '',
  isrc: '',

  primaryartists: [],
  tracks: [
    createEmptyTrack()
  ],

  released: false,
  releaseddate: '',
  releaseon: '',
  tiktok_ytmusic_rerelease_date: '',

  cover: { file: null, name: '', size: 0, url: '' },

  ipl: { file: null, name: '', size: 0, url: '' },

  profileid: null,
  aggregator: '',
  status: 'draft',
});

/**
 * Serialize a release into the FormData the store/update endpoints expect.
 *
 * Tracks go in as ONE tracks field rather than nested form fields. That is
 * not stylistic: a multi-track release with five artist/contributor arrays per
 * track overruns PHP's max_input_vars and the tail is dropped silently.
 * See docs/solutions/data-integrity/max-input-vars-tracks-json.md
 */
export function buildReleaseFormData(release: ReleaseData): FormData {
  const form = new FormData();

  const scalars: Record<string, string> = {
    type: release.type ?? '',
    title: release.title,
    titlelang: release.titlelang,
    recordlabel: release.recordlabel,
    version: release.version != null ? String(release.version) : '',
    genre: release.genre != null ? String(release.genre) : '',
    subgenre: release.subgenre != null ? String(release.subgenre) : '',
    upc: release.upc,
    released: release.released ? '1' : '0',
    releaseddate: release.releaseddate,
    releaseon: release.releaseon,
    tiktok_ytmusic_rerelease_date: release.tiktok_ytmusic_rerelease_date,
  };

  for (const [key, value] of Object.entries(scalars)) form.append(key, value);

  if (release.profileid != null) form.append('profileid', String(release.profileid));
  // Sent even when empty, so staff can clear it. Ignored for customers.
  form.append('aggregator', release.aggregator ?? '');
  // Admin status override. Never sent by customers: the picker that sets it is
  // rendered only under capabilities.canSetStatus, and the server whitelists it.
  if (release.status) form.append('status', release.status);

  form.append('primaryartists', JSON.stringify(release.primaryartists));

  // Cover/IPL: send the File when staged, else the persisted url (empty = delete).
  appendFileField(form, 'cover', release.cover);
  appendFileField(form, 'ipl', release.ipl);

  // File objects cannot be serialized; uid is a client-only React key; and
  // splitSheetId is persisted as split_sheet_id (B3).
  const tracks = release.tracks.map((track, index) => {
    const { uid: _u, splitSheetId: _s, ...rest } = track;
    return {
      ...rest,
      fullAudio: audioToJson(track.fullAudio),
      trimmedAudio: audioToJson(track.trimmedAudio),
      split_sheet_id: track.splitSheetId,
      order: index,
    };
  });
  form.append('tracks', JSON.stringify(tracks));

  return form;
}

/** Cover/IPL: send the File when staged, else the persisted url (empty = delete). */
function appendFileField(form: FormData, key: string, value: FileValue): void {
  if (value.file) {
    form.append(key, value.file);
  } else {
    form.append(`${key}_url`, value.url);
  }
}

/** Audio: send the temp (new content) and the persisted url (empty = delete). */
function audioToJson(audio: AudioFileValue) {
  return {
    name: audio.name,
    // A blob url is never sent as the persisted reference.
    url: audio.temp ? '' : audio.url,
    temp: audio.temp,
    duration: audio.duration,
  };
}
