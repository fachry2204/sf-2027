import { useCallback, useEffect, useState } from 'react';
import type { ReleaseFormResponse } from '../shared/api/releaseApi';
import type { AudioFileValue, FileValue, ReleaseSaveResponse } from '../shared/types/common';
import { adoptAudioValue, adoptFileValue } from '../shared/lib/fileValue';
import type { ReleaseData, ReleaseType, Track } from './types/release';
import { createEmptyRelease, createEmptyTrack, generateId, isUntouchedTrack } from './utils';
import { t } from '../shared/lib/i18n';

/**
 * Form state for the release flow: hydration, track updating and payload editing
 * helpers. Separated from the components so the customer wizard and the staff
 * form share one source of truth — the same split usePublishingForm gives the
 * publishing flow.
 */
export interface UseReleaseFormOptions {
  /** Which route group the flow calls. 'admin' wires track/catalog scoping. */
  scope?: 'customer' | 'admin';
}

export function useReleaseForm(
  form: ReleaseFormResponse | null,
  { scope = 'customer' }: UseReleaseFormOptions = {},
) {
  const [formData, setFormData] = useState<ReleaseData>(createEmptyRelease);
  const [dirty, setDirty] = useState(false);

  const updateFormData = useCallback((updates: Partial<ReleaseData>) => {
    setFormData((prev) => ({ ...prev, ...updates }));
    setDirty(true);
  }, []);

  const updateTrack = useCallback((index: number | null, updates: Partial<Track>) => {

    // Modifying 1st track in single also modify the release (title, genre, subgenre, language, primary artists)
    if (formData.type === 'single') {
      setFormData((prev) => ({ ...prev, ...updates }));
    }

    setFormData((prev) => ({
      ...prev,
      tracks: prev.tracks.map((track, i) => (i === index ? { ...track, ...updates } : track)),
    }));
    setDirty(true);
  }, [formData.type]);

  // Hydrate on edit. The server serializes each track with its real DB id but
  // no uid (uid is client-only), so mint one per hydrated track for stable
  // React keys. Backend `{name,size,url}` refs become `{file:null,...}`.
  useEffect(() => {
    if (!form?.release) return;
    const release = form.release as Record<string, unknown>;

    const asFile = (v: unknown): FileValue => {
      const o = (v ?? {}) as { name?: string; size?: number; url?: string };
      return { file: null, name: o.name ?? '', size: o.size ?? 0, url: o.url ?? '' };
    };
    const asAudio = (v: unknown): AudioFileValue => {
      const o = (v ?? {}) as { name?: string; size?: number; url?: string; duration?: number };
      return { file: null, name: o.name ?? '', size: o.size ?? 0, url: o.url ?? '', temp: '', duration: o.duration ?? 0 };
    };

    const tracks = (release.tracks as Array<Record<string, unknown>>) ?? [];
    setFormData((prev) => ({
      ...prev,
      ...(release as unknown as Partial<ReleaseData>),
      cover: asFile(release.cover),
      ipl: asFile(release.ipl),
      tracks: tracks.map((track) => ({
        ...(track as unknown as Track),
        uid: generateId(),
        fullAudio: asAudio(track.fullAudio),
        trimmedAudio: asAudio(track.trimmedAudio),
      })),
    }));
    setDirty(false);
  }, [form]);

  /**
   * Reassign the release to a different customer, discarding everything scoped
   * to the previous one.
   *
   * Attached existing tracks belong to the customer they were picked from, so
   * carrying them across would build B's release out of A's catalogue. The
   * server refuses it (the track ownership check in ReleaseService::store), but
   * only at save time. Status survives: it describes the release, not the owner.
   */
  const changeProfile = useCallback((profileid: number) => {
    setFormData((prev) => ({ ...createEmptyRelease(), profileid, status: prev.status }));
    setDirty(true);
  }, []);

  /**
   * Single releases carry exactly one track, and changing away from album
   * discards the rest — confirmed first, because it is not recoverable.
   */
  const handleTypeChange = useCallback((type: ReleaseType) => {
    setFormData((prev) => {
      if (type === 'single') {
        if (prev.tracks.length > 1) {
          const ok = window.confirm(
            t('Changing to Single will discard all tracks except the first. Continue?'),
          );
          if (!ok) return prev;
        }

        if (prev.tracks.length > 0) {
          const first = { ...prev.tracks[0], isExisting: false, existingTrackId: undefined };
          return { ...prev, type, tracks: [first] };
        }
      }

      // An album starts with no tracks; one that already holds data is kept.
      if (type === 'album') return { ...prev, type, tracks: prev.tracks.filter((track) => !isUntouchedTrack(track)) };

      return { ...prev, type, tracks: prev.tracks.length > 0 ? [prev.tracks[0]] : [createEmptyTrack()] };
    });
    setDirty(true);
  }, []);

  /**
   * In admin scope the track catalog must follow the customer the release is
   * being built for, not the staff member operating the form.
   */
  const ownerProfileId = scope === 'admin' ? formData.profileid : null;

  /**
   * Merge persisted values back after a save so the next save updates rather
   * than duplicates: cover/IPL adopt their server urls, and each track picks up
   * its real id plus the split sheet the server created. Maps the response's
   * tracks onto the form's tracks positionally.
   */
  const adoptSavedRelease = useCallback((result: ReleaseSaveResponse) => {
    const savedTracks = result.tracks ?? [];
    setFormData((prev) => ({
      ...prev,
      cover: adoptFileValue(prev.cover, result.cover),
      ipl: adoptFileValue(prev.ipl, result.ipl),
      tracks: prev.tracks.map((track, index) => {
        const saved = savedTracks[index];
        if (!saved) return track;
        return {
          ...track,
          id: saved.id,
          splitSheetId: saved.split_sheet_id,
          fullAudio: adoptAudioValue(track.fullAudio, saved.fullAudio),
          trimmedAudio: adoptAudioValue(track.trimmedAudio, saved.trimmedAudio),
        };
      }),
    }));
    setDirty(false);
  }, []);

  return {
    formData,
    updateFormData,
    updateTrack,
    changeProfile,
    handleTypeChange,
    adoptSavedRelease,
    ownerProfileId,
    dirty,
    setDirty,
  };
}