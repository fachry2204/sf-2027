import type { AudioFileValue, FileValue, Songwriter } from '../../shared/types/common';
import type { Artist } from '../../shared/types/artist';

export type { Artist };

export type ReleaseType = 'single' | 'album' | null;

export interface RoleEntry {
  id: string;
  name: string;
  /** System\Contributor or System\Production id. */
  role: number | null;
}

/** Matches the Blade's three-value enum, not a boolean. */
export type ExplicitRating = 'non-explicit' | 'explicit' | 'clean';

export interface Track {
  /** Client-only stable key for React lists. Never sent to the server. */
  uid: string;
  /** Real DB id once saved; null while client-only. Server edits by id when present, creates new when null. */
  id: number | null;
  isExisting: boolean;
  /** Catalog track id when isExisting. The backend attaches that row to the release. */
  existingTrackId?: number;

  title: string;
  /** Language of the TITLE. Distinct from lyriclang. */
  titlelang: string;
  version: number | null;
  genre: number | null;
  subgenre: number | null;

  primaryartists: Artist[];
  featuredartists: Artist[];
  contributors: RoleEntry[];
  productions: RoleEntry[];
  songwriters: Songwriter[];
  /**
   * Selected split sheet — share-by-reference: members render from the sheet,
   * never copied into songwriters. Client-only: not persisted (no backend column
   * yet; lands with B3).
   */
  splitSheetId: number | null;
  /** UI only: "select existing" chosen but no sheet picked yet. Never sent to the server. */
  useExistingSheet?: boolean;

  instrumental: boolean;
  lyrics: string;
  lyriclang: string;
  explicit: ExplicitRating;

  isrc: string;
  iswc: string;
  duration: number;

  /** Chunked-upload audio, standardized to the shared file shape. */
  fullAudio: AudioFileValue;
  trimmedAudio: AudioFileValue;
}

export interface ReleaseData {
  type: ReleaseType;

  title: string;
  titlelang: string;
  recordlabel: string;
  version: number | null;
  genre: number | null;
  subgenre: number | null;
  upc: string;
  isrc: string;

  primaryartists: Artist[];
  tracks: Track[];

  released: boolean;
  releaseddate: string;
  releaseon: string;
  tiktok_ytmusic_rerelease_date: string;

  /** Cover art. Required at submit. */
  cover: FileValue;

  /**
   * Izin Penggunaan Lagu — Music Usage License.
   *
   * A file, required when version is not the original. ReleaseService validates
   * it manually at submit because it is not part of the request payload, and
   * deletes it when the version reverts to original.
   */
  ipl: FileValue;

  /** Admin scope only. */
  profileid: number | null;
  aggregator: string;
  status: string;
}

/** System\Version id for "Original". Any other version requires an IPL. */
export const ORIGINAL_VERSION_ID = 1;

export function requiresIpl(version: number | null): boolean {
  return version !== null && version !== ORIGINAL_VERSION_ID;
}
