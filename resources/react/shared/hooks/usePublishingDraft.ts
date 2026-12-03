import { useCallback, useState } from 'react';
import { storePublishing, updatePublishing, type PublishingPayload } from '../api/publishingApi';
import { notify } from '../lib/toast';
import { t } from '../lib/i18n';
import type { PublishingRecordStatus, PublishingSaveResponse, Scope } from '../types/common';

/**
 * Publishing draft/submit.
 *
 * `status` drives which server ruleset applies: 'draft' is permissive, 'pending'
 * enforces required fields, the 100% share total and the owner-first rule. The
 * client mirrors that split rather than inventing its own, so Save Draft works on
 * a half-filled form while Submit still catches everything.
 */
export function usePublishingDraft(initialId: number | null = null, scope: Scope = 'customer') {
  const [publishingId, setPublishingId] = useState<number | null>(initialId);
  const [saving, setSaving] = useState(false);
  const [submitting, setSubmitting] = useState(false);

  const persist = useCallback(
    async (payload: PublishingPayload): Promise<PublishingSaveResponse> => {
      const body = { ...payload, id: publishingId ?? undefined };
      const result = publishingId
        ? await updatePublishing(publishingId, body, scope)
        : await storePublishing(body, scope);
      setPublishingId(result.id);
      return result;
    },
    [publishingId, scope],
  );

  /**
   * `statusOverride` is the admin repair value (StatusOverrideService). It is
   * NOT a submit signal: the server writes it raw and runs no side effects.
   * Customers never pass it, so their status stays draft/pending as before.
   */
  const saveDraft = useCallback(
    async (build: () => PublishingPayload, statusOverride?: PublishingRecordStatus): Promise<PublishingSaveResponse> => {
      setSaving(true);
      try {
        const result = await persist({ ...build(), status: statusOverride ?? 'draft' });
        notify('success', t('Publishing request saved as draft.'));
        return result;
      } finally {
        setSaving(false);
      }
    },
    [persist],
  );

  const submit = useCallback(
    async (build: () => PublishingPayload, statusOverride?: PublishingRecordStatus): Promise<PublishingSaveResponse> => {
      setSubmitting(true);
      try {
        const result = await persist({ ...build(), status: statusOverride ?? 'pending' });
        notify('success', t('Publishing request submitted. All songwriters will be notified.'));
        return result;
      } finally {
        setSubmitting(false);
      }
    },
    [persist],
  );

  return { publishingId, saving, submitting, saveDraft, submit };
}
