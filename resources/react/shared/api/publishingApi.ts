/**
 * Publishing endpoints — /v2/session/publishing/*
 *
 * The existing POST /publishing/store returns a redirect rather than JSON, so
 * these are new JSON variants of the same FormRequest and service.
 */

import { apiDelete, apiGet, apiPost, apiPut, withFallback } from './client';
import { EMPTY_CAPABILITIES } from '../types/common';
import type {
  AmendmentRecipients,
  Capabilities,
  CurrentUser,
  ProfileOption,
  PublishingSaveResponse,
  PublishingRecordStatus,
  PublishingStatusValue,
  Scope,
  Songwriter,
  SplitSheetSummary,
  SplitSheetUsage,
  TrackSummary,
} from '../types/common';
import type { Artist } from '../types/artist';

export interface CatalogRelease {
  id: number;
  title: string;
  tracks: TrackSummary[];
}

export interface PublishingFormOptions {
  profiles: ProfileOption[];
}

export interface PublishingRecord {
  id: number;
  /** The owner. Admin edit mode reads it back so a save cannot reassign it. */
  profileid: number;
  release_id: number | null;
  track_id: number | null;
  publishing_track_id: number | null;
  /** Requests sharing this recording; >1 means an edit corrects it for all of them. */
  publishing_track_shared_count?: number;
  title: string;
  other_title: string | null;
  sample: string | null;
  performer: string;
  primaryartists: Artist[];
  instrumental: boolean;
  duration_minute: number;
  duration_second: number;
  genre: number | null;
  language: string;
  iswc: string | null;
  isrc: string;
  note: string | null;
  status: string;
  /** The request's current round is open or completed — a signing round is in flight. */
  round_in_flight?: boolean;
  source: 'established_split' | 'existing_release' | 'manual_entry' | null;
  accept_terms: boolean;
  split_sheet_id: number | null;
  songwriters: Songwriter[];
}

export interface PublishingFormResponse {
  success: true;
  scope: Scope;
  capabilities: Capabilities;
  currentUser: CurrentUser | null;
  options: PublishingFormOptions;
  releases: CatalogRelease[];
  /** Tracks this profile already holds in another request (the one being edited excluded). */
  requestedTrackIds: number[];
  publishing: PublishingRecord | null;
}

const EMPTY_FORM: PublishingFormResponse = {
  success: true,
  scope: 'customer',
  capabilities: EMPTY_CAPABILITIES,
  currentUser: null,
  options: { profiles: [] },
  releases: [],
  requestedTrackIds: [],
  publishing: null,
};

export const fetchPublishingForm = (
  id?: number | null,
  scope: Scope = 'customer',
  profileId?: number | null,
) => {
  const path = scope === 'admin'
    ? (id ? `/admin/publishing/${id}/form` : '/admin/publishing/form')
    : (id ? `/publishing/${id}/form` : '/publishing/form');

  // profileId tells the admin form which customer's releases and already-
  // requested tracks to return. Ignored outside admin scope.
  const qs = scope === 'admin' && profileId ? `?profileid=${profileId}` : '';

  return withFallback(apiGet<PublishingFormResponse>(path + qs), EMPTY_FORM);
};

/**
 * One track per request — the controller takes a singular track_id, and
 * docs/brainstorms/2026-08-06-publishing-request-flow.md §5 settled it.
 */
export interface PublishingPayload {
  id?: number;
  profileid?: number;
  release_id: number | null;
  track_id: number | null;
  /** A recording described in an earlier request. Mutually exclusive with track_id. */
  publishing_track_id: number | null;
  title: string;
  other_title?: string;
  sample?: string;
  primaryartists?: Artist[];
  instrumental?: boolean;
  performer: string;
  duration_minute: number;
  duration_second: number;
  genre: number | null;
  language: string;
  iswc?: string;
  isrc: string;
  note?: string;
  /**
   * Customers send draft|pending; staff send any settable value, OR the one the
   * record already has — the server accepts the current status as a no-op so a
   * completed or review request can be corrected without being moved. That is
   * why this is the wider record type, not the settable list.
   */
  status: PublishingRecordStatus;
  source?: 'established_split' | 'existing_release' | 'manual_entry';
  /** Literal string 'on' — the validator is `string|in:on`, so a boolean fails. */
  accept_terms: 'on' | '';
  /** Picked sheet, or null to create one from `songwriters`. Pending B3. */
  split_sheet_id: number | null;
  songwriters: Songwriter[];
}

/**
 * Admin writes live behind their own route group, each action gated by can:
 * middleware. Scope decides which group to call; it does NOT decide what the
 * caller may do — capabilities come only from the response.
 */
const base = (scope: Scope) => (scope === 'admin' ? '/admin/publishing' : '/publishing');

export const storePublishing = (payload: PublishingPayload, scope: Scope = 'customer') =>
  apiPost<PublishingSaveResponse>(base(scope), payload);

export const updatePublishing = (id: number, payload: PublishingPayload, scope: Scope = 'customer') =>
  apiPut<PublishingSaveResponse>(`${base(scope)}/${id}`, payload);

export interface PublishingDeletePreview {
  title: string;
  status: string;
  rounds: number;
  signatures: number;
  sheet: { reference: string; outcome: 'kept' | 'unlocked' } | null;
}

/** What a delete would destroy, and what would survive it. */
export const fetchPublishingDeletePreview = (id: number) =>
  apiGet<{ success: true; data: PublishingDeletePreview }>(`/admin/publishing/${id}/delete-preview`);

export const destroyPublishing = (id: number) =>
  apiDelete<{ success: true }>(`/admin/publishing/${id}`);

/** Source for the admin assignment picker, queried as the user types. */
export const searchProfiles = (q: string) =>
  withFallback(
    apiGet<{ success: true; data: ProfileOption[] }>(`/admin/profiles?q=${encodeURIComponent(q)}`),
    { success: true as const, data: [] as ProfileOption[] },
  );

/**
 * Split sheets available for a track. Pending B3 — returns [] until then, which
 * keeps SongwriterManager in inline mode.
 *
 * Read-only by design: a sheet's members change only when a signing round completes.
 */
export const fetchTrackSplitSheets = (trackId: number) =>
  withFallback(
    apiGet<{ success: true; data: SplitSheetSummary[] }>(`/tracks/${trackId}/split-sheets`).then((r) => r.data),
    [] as SplitSheetSummary[],
  );

/**
 * Every split sheet the caller is a member of, each with its associated tracks.
 *
 * Backs the "start from an established split" source: pick the sheet first, then
 * one of the recordings attached to it. That is the reverse of
 * fetchTrackSplitSheets, which is used once a track is already chosen — both
 * directions are needed because the wizard supports entering from either end.
 *
 * Pending B3; returns [] until split_sheets exists.
 *
 * The result is cached in module scope: it is membership-scoped and stable for
 * the page's lifetime, and an album with many tracks would otherwise fire one
 * request per track.
 */
const cachedSplitSheets = new Map<string, Promise<SplitSheetSummary[]>>();

/**
 * `profileId` is admin scope only: staff building a request for a customer need
 * THAT customer's sheets, not their own. The server ignores it for customers.
 *
 * Keyed per scope and profile, because a module-scope cache with one slot would
 * serve the first customer's sheets to every customer picked afterwards.
 */
export const fetchSplitSheets = (scope: Scope = 'customer', profileId?: number | null) => {
  const key = `${scope}:${profileId ? String(profileId) : 'self'}`;

  if (!cachedSplitSheets.has(key)) {
    const qs = scope === 'admin' && profileId ? `?profileid=${profileId}` : '';
    const path = scope === 'admin'
      ? `/admin/publishing/split-sheets${qs}`
      : '/publishing/split-sheets';

    cachedSplitSheets.set(
      key,
      withFallback(
        apiGet<{ success: true; data: SplitSheetSummary[] }>(path).then((r) => r.data),
        [] as SplitSheetSummary[],
      ),
    );
  }

  return cachedSplitSheets.get(key)!;
};

/**
 * fetchSplitSheets memoises per profile for the page's lifetime. An amendment
 * changes a sheet's members, so every cached copy is stale the moment it lands.
 */
export const invalidateSplitSheetCache = () => cachedSplitSheets.clear();

/**
 * Requests this sheet prices, and whether it can be amended right now.
 *
 * Read before an amendment is saved: a sheet is shared, so a one-request
 * correction can reprice several — and a sheet held by an open signing round
 * cannot be amended at all, because approval would rebuild it from the
 * signatures being collected.
 */
export const fetchSplitSheetUsage = (sheetId: number, profileId: number) =>
  apiGet<{ success: true; data: SplitSheetUsage }>(
    `/admin/publishing/split-sheets/${sheetId}/usage?profileid=${profileId}`,
  ).then((r) => r.data);

export interface AmendSplitSheetPayload {
  /** The customer the caller believes owns the sheet. The server refuses a mismatch. */
  profileid: number;
  reason: string;
  members: Songwriter[];
}

/**
 * NOTE the shape. This endpoint answers through jsonSuccess(), which MERGES its
 * payload into the envelope — `{ success, establishmentId, affectedRequests }`,
 * flat. The usage endpoint beside it hand-rolls `{ success, data: {...} }` and
 * nests. Typing this one like that one is what produced "Cannot read properties
 * of undefined (reading 'affectedRequests')".
 */
export interface AmendSplitSheetResponse {
  success: true;
  establishmentId: number | null;
  affectedRequests: number;
  notified: AmendmentRecipients;
}

export const amendSplitSheet = (sheetId: number, payload: AmendSplitSheetPayload) =>
  apiPut<AmendSplitSheetResponse>(`/admin/publishing/split-sheets/${sheetId}`, payload);

/**
 * Who the amendment would reach, before it is saved. Read-only despite the
 * POST: the draft roster goes in the body.
 *
 * Flat, like amendSplitSheet above — jsonSuccess() merges its payload into the
 * envelope. The usage endpoint beside it nests because it hand-rolls its
 * response, and typing one like the other is what produced "Cannot read
 * properties of undefined".
 */
export const previewAmendmentRecipients = (sheetId: number, payload: AmendSplitSheetPayload) =>
  apiPost<{ success: true; state: 'ok' | 'not_established' | 'unchanged' } & AmendmentRecipients>(
    `/admin/publishing/split-sheets/${sheetId}/recipients`,
    payload,
  );
