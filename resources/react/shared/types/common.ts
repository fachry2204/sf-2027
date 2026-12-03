/**
 * Shared types for the publishing and release wizards.
 *
 * Field names are the BACKEND's, deliberately — `ktp_num`, `lmk`, `share` rather than
 * friendlier client-side names. There is no mapping layer, so this file doubles as the
 * spec the /v2/session endpoints are built against.
 *
 * See docs/plans/2026-08-09-session-v2-api-contract.md
 */

export type Source = 'release' | 'publishing';

/* -------------------------------------------------------------------------- */
/* Files                                                                       */
/* -------------------------------------------------------------------------- */

export interface FileValue {
  /** The staged File. Non-null only while a NEW file is staged (pre-save). */
  file: File | null;
  /** Original filename, for display. */
  name: string;
  /** File size in bytes, for display. Persisted like `name` so it survives refresh. */
  size: number;
  /** Display URL: `blob:` right after upload, server URL after save/refresh. */
  url: string;
}

export interface AudioFileValue extends FileValue {
  /** Chunk-merge temp name. Client-only; empty once persisted. */
  temp: string;
  /** Duration in seconds. */
  duration: number;
}

/* -------------------------------------------------------------------------- */
/* Songwriters                                                                 */
/* -------------------------------------------------------------------------- */

/**
 * Mirrors App\Enums\SongwriterRole. Both the publishing and release backends
 * validate `in:author,composer,author_composer` today — this is live validation,
 * not a future contract. Labels are translated and come from the API.
 */
export type SongwriterRole = 'author' | 'composer' | 'author_composer';

/**
 * One split-sheet member / songwriter entry.
 *
 * Release currently persists only `name` and `role` (ReleaseService drops the rest);
 * publishing persists all nine. The extra fields are collected regardless — they land
 * for real when split sheets ship (B3).
 */
export interface Songwriter {
  /**
   * A saved split-sheet member's database id. Absent on rows made in the browser —
   * the submit rules require `songwriters.*.id` to be an integer, so never invent one.
   */
  id?: string;
  name: string;
  role: SongwriterRole;
  /** Percent. Totals must reach 100 within ±0.01, matching the server. */
  share: number;
  email?: string;
  /** Citizen ID (KTP). Restricted PII — never log, never persist client-side. */
  ktp_num?: string;
  phone?: string;
  publisher?: string;
  /** Performing rights society. Named `lmk` server-side, not `pro`. */
  lmk?: string;
}

/* -------------------------------------------------------------------------- */
/* Reference data                                                              */
/* -------------------------------------------------------------------------- */

/**
 * A System\* lookup row (Genre, Subgenre, Version, Contributor, Production).
 *
 * `legacy` marks a soft-deprecated option: it is no longer selectable for new
 * records but must stay visible when the record being edited already holds it.
 * See docs/solutions/validation/soft-deprecation.md
 */
export interface Option {
  id: number;
  name: string;
  legacy: boolean;
}

export interface SubgenreOption extends Option {
  genreid: number;
}

export interface LanguageOption {
  /** ISO code, max 3 chars — this is what the backend stores. */
  code: string;
  name: string;
}

export interface RoleOption {
  id: SongwriterRole;
  name: string;
}

export interface ValueLabel {
  value: string;
  label: string;
}

/* -------------------------------------------------------------------------- */
/* Session / authorization                                                     */
/* -------------------------------------------------------------------------- */

/**
 * The authenticated user, used to seed songwriter #1.
 *
 * StorePublishingRequest::after() requires the first songwriter to match this
 * exactly on name, email and ktp_num — without the seed, every non-draft submit
 * fails with a message the user cannot act on.
 */
export interface CurrentUser {
  id: number;
  full_name: string;
  email: string;
  ktp_num: string;
  phone: string;
}

export type Scope = 'customer' | 'admin';

/**
 * What the caller may do, resolved server-side from their role.
 * Never derived from the DOM or a query parameter — that would be an
 * authorization hole rather than a rendering decision.
 */
export interface Capabilities {
  canSelectProfile: boolean;
  canEditNote: boolean;
  canSetStatus: boolean;
  canSetAggregator: boolean;
  songwriterVariant: 'freeform' | 'picker';
}

/**
 * The "no capabilities" baseline, shared by every fallback that needs one.
 *
 * Four copies of this literal used to exist (BootstrapContext, useFormBootstrap,
 * releaseApi, publishingApi), so adding a field meant remembering all four.
 */
export const EMPTY_CAPABILITIES: Capabilities = {
  canSelectProfile: false,
  canEditNote: false,
  canSetStatus: false,
  canSetAggregator: false,
  songwriterVariant: 'freeform',
};

export interface ProfileOption {
  id: number;
  name: string;
}

/* -------------------------------------------------------------------------- */
/* Admin status override                                                       */
/*                                                                             */
/* Mirrors StatusOverrideService. Setting a status here is a RAW WRITE: it runs */
/* no lifecycle side effects, sends no notifications, and establishes no split  */
/* sheet. The lifecycle buttons still do the real work.                        */
/* -------------------------------------------------------------------------- */

export const RELEASE_STATUSES = [
  'draft', 'pending', 'review', 'uploading', 'released', 'rejected', 'revision',
] as const;

/** completed/expired/cancelled are deliberately absent — see StatusOverrideService. */
export const PUBLISHING_STATUSES = ['draft', 'pending', 'review', 'rejected'] as const;

export type ReleaseStatusValue = (typeof RELEASE_STATUSES)[number];
export type PublishingStatusValue = (typeof PUBLISHING_STATUSES)[number];

/**
 * What a record's status can actually BE, as opposed to what staff may set.
 *
 * PUBLISHING_STATUSES is the settable list — it drives the admin dropdown. A
 * record can still BE `completed`, `expired` or `cancelled`, even though staff
 * cannot set those directly.
 */
export type PublishingRecordStatus =
  | PublishingStatusValue
  | 'completed'
  | 'expired'
  | 'cancelled';

/* -------------------------------------------------------------------------- */
/* API envelopes                                                               */
/* -------------------------------------------------------------------------- */

export interface ApiSuccess {
  success: true;
}

/**
 * Normalized failure shape. `part` + `position` are what let the wizard jump the
 * user to the offending step and track rather than showing a generic banner.
 */
export interface ApiError {
  success: false;
  message: string;
  part: 'release' | 'track' | 'publishing' | null;
  /** Track index when `part === 'track'`, else null. */
  position: number | null;
  errors: Record<string, string[]>;
}

/** Shared shape of both form-bootstrap endpoints. */
export interface FormResponse<TRecord, TOptions> extends ApiSuccess {
  scope: Scope;
  capabilities: Capabilities;
  currentUser: CurrentUser;
  options: TOptions;
  /** Null on create; the full record on edit. */
  record: TRecord | null;
}

/* -------------------------------------------------------------------------- */
/* Tracks and split sheets                                                     */
/* -------------------------------------------------------------------------- */

/**
 * A track as returned by the catalog endpoint, used by the publishing picker.
 *
 * `isInContract` drives Step 1's selectable/unselectable partition; everything
 * split-sheet related is read from `splitSheet` rather than from flags copied up
 * onto the track.
 */
export interface TrackSummary {
  /**
   * Which table this row came from. A sheet's listing merges catalogue tracks
   * with recordings described in publishing requests, and the two tables number
   * independently — so `id` alone cannot identify an entry. Every comparison and
   * React key uses `${kind}:${id}`.
   */
  kind: 'track' | 'publishing_track';
  id: number;
  title: string;
  performer: string;
  genre: number;
  /** Note: this is the TITLE language (`titlelang`), not the lyric language. Intentional. */
  language: string;
  isrc: string;
  iswc: string | null;
  /** Whether the recording has no vocals; drives composer-only and presence rules. */
  instrumental: boolean;
  duration_minute: number;
  duration_second: number;
  sample: string | null;
  songwriters: Songwriter[];
  isInContract: boolean;
  contractDetails: string | null;
  /**
   * The split sheet this track uses, or null when it has none.
   *
   * Same shape the sheet listing returns, minus its own `associatedTracks` — the
   * sheet lists its tracks and a track carries its sheet, so the backend omits
   * one side to keep the pair from nesting forever.
   */
  splitSheet: SplitSheetSummary | null;
  /** Latest released release's cover art (legacy signed file.access URL). Null when none. */
  coverUrl: string | null;
}

export type SplitSheetState = 'open' | 'ready' | 'established';

/**
 * A split sheet offered for a track.
 *
 * `editable` / `selectable` / `reason` are computed by the backend and obeyed
 * verbatim — never re-derived from `state`, because those rules keep moving.
 *
 * Note that ESTABLISHED is not LOCKED: an established sheet is selectable and
 * read-only (the good path — reuse an agreed split, skip signing), whereas a
 * locked sheet is temporarily unavailable because another request holds it.
 */
export interface SplitSheetSummary {
  id: number;
  title: string;
  label: string;
  isMember: boolean;
  selectable: boolean;
  editable: boolean;
  primaryArtist: string | null;
  reference: string | null;
  iswc: string | null;
  state: SplitSheetState;
  trackId: number;
  locked: boolean;
  reason: string | null;
  members: Songwriter[];
  associatedTracks?: TrackSummary[];
}

/** One request a split sheet decides the split for. */
export interface SplitSheetUsageRequest {
  id: number;
  title: string | null;
  status: string;
}

/** Counts only. The admin can already see the addresses in the form they are editing. */
export interface AmendmentRecipients {
  songwriters: number;
  owners: number;
  skipped: number;
  invited?: number;
}

/**
 * What the confirmation step knows. `state` says WHY a count of zero is zero;
 * 'failed' is the client's own state for a preview request that did not come
 * back, which must never be shown as "nobody will be emailed".
 */
export interface AmendmentPreview extends AmendmentRecipients {
  state: 'ok' | 'not_established' | 'unchanged' | 'failed';
}

/**
 * What staff need to know before amending a sheet: how much it prices, and
 * whether it can be touched at all right now.
 */
export interface SplitSheetUsage {
  count: number;
  state: SplitSheetState;
  /** Held by an open signing round — approval would discard any amendment. */
  locked: boolean;
  /** The sheet's owner. May differ from the request's: a co-writer may be a member. */
  profileid: number;
  ownerName: string | null;
  requests: SplitSheetUsageRequest[];
}

/* -------------------------------------------------------------------------- */
/* Save responses                                                              */
/* -------------------------------------------------------------------------- */

export interface ReleaseSaveResponse extends ApiSuccess {
  id: number;
  tracks: {
    id: number;
    split_sheet_id: number | null;
    fullAudio: { name: string | null; size: number | null; url: string | null };
    trimmedAudio: { name: string | null; size: number | null; url: string | null };
  }[];
  cover: { name: string | null; size: number | null; url: string | null };
  ipl: { name: string | null; size: number | null; url: string | null };
}

export interface PublishingSaveResponse extends ApiSuccess {
  id: number;
  status: 'draft' | 'pending';
  /** Where the Blade flow would have redirected; lets React match it without hardcoding routes. */
  redirect: string;
}
