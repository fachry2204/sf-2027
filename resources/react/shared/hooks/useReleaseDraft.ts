import { useCallback, useState } from 'react';
import { asUpdatePayload, storeRelease, submitRelease, updateRelease } from '../api/releaseApi';
import { ApiRequestError } from '../api/client';
import { uploadsInFlight } from './useTrackUpload';
import { notify } from '../lib/toast';
import { t } from '../lib/i18n';
import type { ReleaseSaveResponse, Scope } from '../types/common';

/** Saving mid-upload persists a track without its audio, so refuse until every upload lands. */
function assertNoUploadsInFlight(): void {
  if (uploadsInFlight() > 0) {
    throw new ApiRequestError(0, t('Wait for the track upload to finish before saving.'));
  }
}

/**
 * Create or update. A dropped send (status 0) with a picked cover/IPL attached is
 * most often that file becoming unreadable after it was picked — every retry then
 * fails identically — so point the user at re-picking it rather than their network.
 */
async function persist(releaseId: number | null, form: FormData, scope: Scope): Promise<ReleaseSaveResponse> {
  try {
    return releaseId
      ? await updateRelease(releaseId, asUpdatePayload(form), scope)
      : await storeRelease(form, scope);
  } catch (e) {
    const hasPickedFile = ['cover', 'ipl'].some((key) => form.get(key) instanceof File);
    if (e instanceof ApiRequestError && e.status === 0 && hasPickedFile) {
      throw new ApiRequestError(0, t('The cover or IPL file could not be sent. Please select the file again; if this keeps happening, check your connection.'));
    }
    throw e;
  }
}

/**
 * Release persistence.
 *
 * The store/update handshake the Blade uses and the React wizard never had: the
 * first save POSTs and the response carries the new id; every later save PUTs
 * against it. Without holding that id, pressing Save twice creates two releases.
 *
 * `tracks` in the response maps positionally onto the tracks that were sent, so
 * client-side temp ids can be swapped for persisted ones after the first save.
 */
export function useReleaseDraft(initialId: number | null = null, scope: Scope = 'customer') {
  const [releaseId, setReleaseId] = useState<number | null>(initialId);
  const [saving, setSaving] = useState(false);
  const [submitting, setSubmitting] = useState(false);
  const [lastSavedAt, setLastSavedAt] = useState<Date | null>(null);

  /** Throws on failure; callers pass the error to useFieldErrors().capture. */
  const save = useCallback(
    async (buildForm: () => FormData): Promise<ReleaseSaveResponse> => {
      assertNoUploadsInFlight();
      setSaving(true);
      try {
        const form = buildForm();
        const isCreate = releaseId === null;
        const result = await persist(releaseId, form, scope);

        setReleaseId(result.id);
        setLastSavedAt(new Date());
        notify('success', t('Draft saved.'));

        return result;
      } finally {
        setSaving(false);
      }
    },
    [releaseId, scope],
  );

  /**
   * Submit for review. The server validates here rather than on save, so this is
   * where a half-filled draft is rejected.
   */
  const submit = useCallback(
    async (buildForm: () => FormData): Promise<number> => {
      assertNoUploadsInFlight();
      setSubmitting(true);
      try {
        // Persist current edits first — submit validates what is stored, not what
        // is on screen, so skipping this validates a stale copy.
        const form = buildForm();
        const saved = await persist(releaseId, form, scope);

        setReleaseId(saved.id);
        await submitRelease(saved.id);
        notify('success', t('Release submitted for review.'));
        return saved.id;
      } finally {
        setSubmitting(false);
      }
    },
    [releaseId, scope],
  );

  return { releaseId, saving, submitting, lastSavedAt, save, submit };
}
