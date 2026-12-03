/**
 * Shared reference data — /v2/session/common/*
 *
 * These lookups are neither publishing- nor release-specific and do not change
 * per record, so both wizards read them from one place and the results are
 * cached in module scope for the page's lifetime.
 *
 * SOFT-DEPRECATED OPTIONS
 * ----------------------
 * System tables carry `is_active`. A retired option must stay selectable on a
 * record that already holds it, or editing an old record silently blanks the
 * field and the next save writes null.
 *
 * The project already solved this — see docs/solutions/validation/soft-deprecation.md
 * §4 — with a `?current=<id>` parameter that appends the held value to the active
 * list. It is live in ReleasesController::get_subgenre() and the Blade calls it
 * that way. We use the same pattern rather than inventing a second one.
 *
 * So: pass `current` whenever editing an existing record.
 */

import { apiGet, withFallback } from './client';
import type { LanguageOption, Option, RoleOption, SubgenreOption } from '../types/common';

interface Envelope<T> {
  success: true;
  data: T;
}

/**
 * Cache keyed by full path INCLUDING ?current=, so a create-mode request and an
 * edit-mode request for a retired value are separate entries rather than one
 * poisoning the other.
 */
const cache = new Map<string, Promise<unknown>>();

function cached<T>(path: string, fallback: T): Promise<T> {
  const hit = cache.get(path);
  if (hit) return hit as Promise<T>;

  const promise = withFallback(
    apiGet<Envelope<T>>(path).then((r) => r.data),
    fallback,
  ).catch((e) => {
    // A failed fetch must not be cached, or one blip disables the select forever.
    cache.delete(path);
    throw e;
  });

  cache.set(path, promise);
  return promise;
}

function withCurrent(path: string, current?: number | null): string {
  return current ? `${path}?current=${current}` : path;
}

export const fetchGenres = (current?: number | null) =>
  cached<Option[]>(withCurrent('/common/genres', current), []);

export const fetchSubgenres = (genreId: number, current?: number | null) =>
  cached<SubgenreOption[]>(withCurrent(`/common/genres/${genreId}/subgenres`, current), []);

export const fetchVersions = (current?: number | null) =>
  cached<Option[]>(withCurrent('/common/versions', current), []);

export const fetchContributorRoles = (current?: number | null) =>
  cached<Option[]>(withCurrent('/common/contributor-roles', current), []);

export const fetchProductionRoles = (current?: number | null) =>
  cached<Option[]>(withCurrent('/common/production-roles', current), []);

export const fetchSongwriterRoles = () =>
  cached<RoleOption[]>('/common/songwriter-roles', []);

export const fetchLanguages = () =>
  cached<LanguageOption[]>('/common/languages', []);


/** Test/debug helper. Not used in the wizards. */
export function clearCommonCache(): void {
  cache.clear();
}
