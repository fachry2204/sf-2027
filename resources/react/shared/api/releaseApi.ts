/**
 * Release endpoints — /v2/session/releases/*
 *
 * Mirrors the existing /releases/_ajax/* group. The duplication is deliberate:
 * the old paths are consumed by the production Alpine form, so the React contract
 * can move without risking it.
 */

import { apiDelete, apiGet, apiPost, apiPut, withFallback } from './client';
import { EMPTY_CAPABILITIES } from '../types/common';
import type {
  Capabilities,
  CurrentUser,
  ProfileOption,
  ReleaseSaveResponse,
  Scope,
  TrackSummary,
} from '../types/common';

export interface ReleaseFormOptions {
  aggregators: string[];
  profiles: ProfileOption[];
}

export interface ReleaseFormResponse {
  success: true;
  scope: Scope;
  capabilities: Capabilities;
  currentUser: CurrentUser | null;
  options: ReleaseFormOptions;
  release: Record<string, unknown> | null;
}

const EMPTY_FORM: ReleaseFormResponse = {
  success: true,
  scope: 'customer',
  capabilities: EMPTY_CAPABILITIES,
  currentUser: null,
  options: { aggregators: [], profiles: [] },
  release: null,
};

/**
 * Admin writes live behind their own route group, each action gated by can:
 * middleware. Scope decides which group to call; it does NOT decide what the
 * caller may do — capabilities come only from the response.
 */
const base = (scope: Scope) => (scope === 'admin' ? '/admin/releases' : '/releases');

/** Bootstrap. `id` present means edit mode. */
export const fetchReleaseForm = (id?: number | null, scope: Scope = 'customer') =>
  withFallback(
    apiGet<ReleaseFormResponse>(id ? `${base(scope)}/${id}/form` : `${base(scope)}/form`),
    EMPTY_FORM,
  );

/**
 * Create. Body is FormData carrying tracks, cover and ipl.
 *
 * Tracks are serialized into a single JSON field rather than sent as nested form
 * fields — see docs/solutions/data-integrity/max-input-vars-tracks-json.md.
 * Sending them individually silently truncates multi-track releases past
 * PHP's max_input_vars.
 */
export const storeRelease = (body: FormData, scope: Scope = 'customer') =>
  apiPost<ReleaseSaveResponse>(base(scope), body);

export const updateRelease = (id: number, body: FormData, scope: Scope = 'customer') =>
  apiPost<ReleaseSaveResponse>(`${base(scope)}/${id}`, body);

/** What a delete would destroy, and what would survive it. */
export const fetchReleaseDeletePreview = (id: number) =>
  apiGet<{ success: true; data: ReleaseDeletePreview }>(`/admin/releases/${id}/delete-preview`);

export const destroyRelease = (id: number) =>
  apiDelete<{ success: true }>(`/admin/releases/${id}`);

export interface ReleaseDeletePreview {
  title: string;
  status: string;
  tracks_deleted: string[];
  tracks_kept: number;
  files: number;
}

/** Validation runs here, not on save — mirroring ReleaseService::validate*(). */
export const submitRelease = (id: number) => apiPost<{ success: true }>(`/releases/${id}/submit`);

export interface ReleaseDetailFile {
  name: string;
  size: number;
  url: string;
}

export interface ReleaseDetailTrack {
  id: number;
  title: string;
  primaryartists: { name: string; social?: string; spotify?: string }[];
  fullAudio: ReleaseDetailFile;
  trimmedAudio: ReleaseDetailFile;
}

export interface ReleaseHistoryEntry {
  action: string;
  message: string;
  type: string;
  created_at: string;
  user: string | null;
}

export interface ReleaseDetail {
  id: number;
  type: 'single' | 'album';
  title: string;
  status: string;
  reason: string | null;
  aggregator: string | null;
  upc: string | null;
  releaseon: string | null;
  releaseddate: string | null;
  tiktok_ytmusic_rerelease_date: string | null;
  primaryartists: { name: string; social?: string; spotify?: string }[];
  cover: ReleaseDetailFile;
  ipl: ReleaseDetailFile;
  tracks: ReleaseDetailTrack[];
  histories: ReleaseHistoryEntry[];
}

/** Read-only release detail for the customer show page. */
export const fetchReleaseDetail = (id: number) =>
  apiGet<{ success: true; release: ReleaseDetail }>(`/releases/${id}`).then((r) => r.release);

export const fetchReleaseTracks = (releaseId: number) =>
  withFallback(
    apiGet<{ success: true; data: TrackSummary[] }>(`/releases/${releaseId}/tracks`).then((r) => r.data),
    [] as TrackSummary[],
  );

/** Server-side search by track title or ISRC (`?q=`). `scope` picks the route group. */
export const fetchAvailableTracks = (query = '', scope: Scope = 'customer', profileId?: number | null) =>
  withFallback(
    apiGet<{ success: true; data: TrackSummary[] }>(
      buildAvailableTracksPath(query, scope, profileId),
    ).then((r) => r.data),
    [] as TrackSummary[],
  );

const buildAvailableTracksPath = (query: string, scope: Scope, profileId?: number | null) => {
  const params = new URLSearchParams();
  if (query) params.set('q', query);
  if (scope === 'admin' && profileId) params.set('profileid', String(profileId));
  const qs = params.toString();

  // The admin copy of this route is the only one that honours profileid; the
  // customer route ignores it however many permissions the caller holds.
  const prefix = scope === 'admin'
    ? '/admin/releases/tracks/available'
    : '/releases/tracks/available';

  return `${prefix}${qs ? `?${qs}` : ''}`;
};

/**
 * Full catalog for the "use existing track" pickers, fetched ONCE and cached
 * for the page's lifetime.
 *
 * Mirrors cachedSplitSheets in publishingApi.ts: the catalog is profile-scoped
 * and stable, and many pickers (one per track accordion) would otherwise each
 * fire their own request. The promise is kicked off eagerly on app boot so the
 * data is warm before any picker opens.
 */
const cachedAvailableTracks = new Map<string, Promise<TrackSummary[]>>();

const cacheKey = (scope: Scope, profileId?: number | null) =>
  `${scope}:${profileId ? String(profileId) : 'self'}`;

/**
 * `profileId` is admin scope only: staff building a release for a customer need
 * THAT customer's catalogue. The server ignores it without view-releases-all.
 *
 * Keyed per scope and profile — one shared slot would serve the first
 * customer's tracks to every customer picked afterwards.
 */
export const getAvailableTracks = (scope: Scope = 'customer', profileId?: number | null) => {
  const key = cacheKey(scope, profileId);

  if (!cachedAvailableTracks.has(key)) {
    cachedAvailableTracks.set(key, fetchAvailableTracks('', scope, profileId));
  }

  return cachedAvailableTracks.get(key)!;
};

/** Fire-and-forget warm-up at page load. Safe to call multiple times. */
export const prefetchAvailableTracks = () => {
  getAvailableTracks().catch(() => {
    // The pickers surface their own error state; prefetch failure is silent.
  });
};

/** Force a fresh fetch and reseed the cache (used by the picker's Retry). */
export const refreshAvailableTracks = (scope: Scope = 'customer', profileId?: number | null) => {
  const promise = fetchAvailableTracks('', scope, profileId);
  cachedAvailableTracks.set(cacheKey(scope, profileId), promise);
  return promise;
};

/**
 * PUT cannot carry multipart in PHP, so updates POST with _method spoofing —
 * the same trick the Blade forms use.
 */
export function asUpdatePayload(form: FormData): FormData {
  form.append('_method', 'PUT');
  return form;
}

export { apiPut };
