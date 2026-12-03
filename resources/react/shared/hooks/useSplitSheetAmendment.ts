import { useCallback, useEffect, useMemo, useState } from 'react';
import {
  amendSplitSheet,
  fetchSplitSheetUsage,
  invalidateSplitSheetCache,
  previewAmendmentRecipients,
} from '../api/publishingApi';
import { notify } from '../lib/toast';
import { t } from '../lib/i18n';
import type { AmendmentPreview, Songwriter, SplitSheetUsage } from '../types/common';

/**
 * Staff amendment of a split sheet's roster.
 *
 * Owns the whole mutation: the draft roster, the reason, the share total and
 * the save. The panel renders it and nothing else, so the form stays a view.
 *
 * Usage is fetched as soon as a sheet is selected rather than on save, so the
 * blast radius ("this prices 4 requests", "this sheet is in a signing round")
 * is on screen while the roster is being edited, not after.
 */
export function useSplitSheetAmendment(sheetId: number | null, profileId: number | null) {
  const [usage, setUsage] = useState<SplitSheetUsage | null>(null);
  const [usageLoading, setUsageLoading] = useState(false);
  const [draft, setDraft] = useState<Songwriter[]>([]);
  const [reason, setReason] = useState('');
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [preview, setPreview] = useState<AmendmentPreview | null>(null);
  const [previewing, setPreviewing] = useState(false);

  useEffect(() => {
    let cancelled = false;

    if (sheetId == null || profileId == null) {
      setUsage(null);
      return;
    }

    setUsageLoading(true);
    fetchSplitSheetUsage(sheetId, profileId)
      .then((data) => { if (!cancelled) setUsage(data); })
      .catch(() => { if (!cancelled) setUsage(null); })
      .finally(() => { if (!cancelled) setUsageLoading(false); });

    return () => { cancelled = true; };
  }, [sheetId, profileId]);

  const total = useMemo(
    () => draft.reduce((sum, w) => sum + (Number(w.share) || 0), 0),
    [draft],
  );

  /**
   * The WHOLE roster, not just shares. An amendment may add or remove people and
   * change any field — the server accepts all of them and syncMembers() diffs
   * the result, so there is no reason for the form to be narrower.
   */
  const setMembers = useCallback((members: Songwriter[]) => setDraft(members), []);

  /** Seed from what the SHEET holds, and clear anything left from another sheet. */
  const reset = useCallback((members: Songwriter[]) => {
    setDraft(members);
    setReason('');
    setError(null);
    setPreview(null);
  }, []);

  /**
   * Step one of saving: ask the server who this reaches, then show the
   * confirmation. One request per save attempt rather than one per keystroke,
   * and the count appears where the decision is actually made.
   */
  const requestPreview = useCallback(async () => {
    if (sheetId == null || profileId == null) return;

    setPreviewing(true);
    setError(null);
    try {
      const result = await previewAmendmentRecipients(sheetId, {
        profileid: profileId, reason, members: draft,
      });
      setPreview({
        songwriters: result.songwriters,
        owners: result.owners,
        skipped: result.skipped,
        state: result.state,
      });
    } catch (e) {
      // NOT zeros. A failed check and "nobody will be emailed" are opposite
      // answers, and the zero is the reassuring one — showing it for a question
      // that was never answered is how an admin confirms a mass email believing
      // it reaches nobody. The save stays available; this is information, not a
      // gate.
      setPreview({ songwriters: 0, owners: 0, skipped: 0, state: 'failed' });
    } finally {
      setPreviewing(false);
    }
  }, [sheetId, profileId, reason, draft]);

  const cancelPreview = useCallback(() => setPreview(null), []);

  // The editor stays live underneath the confirmation, so the roster can move
  // after the count is on screen. Any edit retires the confirmation and sends
  // the admin back to the Save button, or they would confirm one number and
  // send another. Kept as an effect rather than folded into the setters because
  // reset() replaces the draft too, and a confirmation surviving a sheet switch
  // is the same bug wearing a different hat.
  useEffect(() => { setPreview(null); }, [draft, reason]);

  const amend = useCallback(async (): Promise<boolean> => {
    if (sheetId == null || profileId == null) return false;

    setSaving(true);
    setError(null);
    try {
      const result = await amendSplitSheet(sheetId, {
        profileid: profileId,
        reason,
        members: draft,
      });

      // The picker's module-scope cache still holds the old members.
      invalidateSplitSheetCache();
      const notified = (result.notified?.songwriters ?? 0) + (result.notified?.owners ?? 0);
      notify(
        'success',
        notified > 0
          ? t('Split sheet amended. :count people notified.', { count: notified })
          : (result.affectedRequests > 1
            ? t('Split sheet amended. :count requests use it.', { count: result.affectedRequests })
            : t('Split sheet amended.')),
      );

      // Functional update: the fallback must not close over a pre-call `usage`,
      // and `usage` must not be a dependency of this callback.
      const refreshed = await fetchSplitSheetUsage(sheetId, profileId).catch(() => null);
      setUsage((prev) => refreshed ?? prev);

      setReason('');
      setPreview(null);
      return true;
    } catch (e) {
      setError(e instanceof Error ? e.message : t('Failed to amend the split sheet.'));
      return false;
    } finally {
      setSaving(false);
    }
  }, [sheetId, profileId, reason, draft]);

  return {
    usage, usageLoading,
    draft, setMembers, reset,
    reason, setReason,
    total, amend, saving, error,
    preview, previewing, requestPreview, cancelPreview,
  };
}
