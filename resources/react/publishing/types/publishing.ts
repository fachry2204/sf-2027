import type { PublishingRecordStatus, PublishingStatusValue, Songwriter, TrackSummary } from '../../shared/types/common';
import type { Artist } from '../../shared/types/artist';

export type DataSourceType = 'established_split' | 'existing_release' | 'manual_entry';

/**
 * Track metadata being registered.
 *
 * Duration is two integers rather than an "03:45" string: the backend columns are
 * duration_minute (<=99) and duration_second (<=59).
 */
export interface TrackMetadata {
  title: string;
  other_title: string;
  performer: string;
  primaryartists: Artist[];
  duration_minute: number;
  duration_second: number;
  /** Integer FK, not a display name. */
  genre: number | null;
  /** ISO code, max 3 chars. */
  language: string;
  isrc: string;
  iswc: string;
  /** Sample URL. Required when no track_id is supplied. */
  sample: string;
  instrumental: boolean;
}

export function emptyMetadata(): TrackMetadata {
  return {
    title: '',
    other_title: '',
    performer: '',
    primaryartists: [],
    duration_minute: 0,
    duration_second: 0,
    genre: null,
    language: 'id',
    // Deliberately blank. The prototype generated a plausible ISRC with
    // Math.random(); an ISRC is an industry identifier and a fake one in
    // submitted data is worse than an empty field.
    isrc: '',
    iswc: '',
    sample: '',
    instrumental: false,
  };
}

/**
 * One request registers ONE track.
 *
 * The multi-track surface (selectedTrackIds, singleSelectedTrackId,
 * trackSettings) is gone: the controller takes a singular track_id, and
 * docs/brainstorms/2026-08-06-publishing-request-flow.md §5 settled it. Batch
 * submission would also have minted a signing round per request, emailing every
 * co-writer once per track for the same composition.
 */
export interface PublishingFormData {
  dataSource: DataSourceType;

  /** Catalog selection. Null in manual-entry mode. */
  releaseId: number | null;
  trackId: number | null;

  /**
   * A recording described in an earlier publishing request, chosen from an
   * established sheet's listing. Mutually exclusive with `trackId`: a request
   * draws on a catalogue track or on a described recording, never both.
   */
  publishingTrackId: number | null;

  /** Chosen split sheet, or null to create one from `songwriters`. Pending B3. */
  splitSheetId: number | null;

  metadata: TrackMetadata;
  songwriters: Songwriter[];

  note: string;

  /**
   * Single acknowledgement. The Blade has one checkbox whose label IS the Post
   * Term Period clause; the prototype's second box had no backing field.
   */
  acceptTerms: boolean;

  /** Admin scope only. */
  profileId: number | null;

  /**
   * Admin scope only: the status override. A RAW WRITE — it runs no lifecycle
   * side effects. Customers never set it; their submit path supplies
   * draft/pending as before.
   */
  status: PublishingRecordStatus;

  /**
   * The request's current signing round is open or completed. Admin scope: gates
   * the in-flight roster editor instead of `status`, which is a raw write.
   */
  roundInFlight: boolean;
}

export interface Step1Props {
  formData: PublishingFormData;
  releases: Array<{ id: number; title: string; tracks: TrackSummary[] }>;
  onChangeDataSource: (type: DataSourceType) => void;
  onSelectRelease: (releaseId: number) => void;
  onSelectRecording: (selection: { trackId: number | null; publishingTrackId: number | null }) => void;
  onUpdateMetadata: (patch: Partial<TrackMetadata>) => void;
  fieldError: (key: string) => string | undefined;
}
