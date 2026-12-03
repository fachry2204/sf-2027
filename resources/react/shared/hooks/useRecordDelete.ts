import { useCallback, useState } from 'react';
import type { DeletePreviewLine } from '../components/DeleteConfirmModal';
import { notify } from '../lib/toast';
import { t } from '../lib/i18n';

interface Options<TPreview> {
  recordId: number | null;
  /** Admin scope only; the hook is inert otherwise. */
  enabled: boolean;
  fetchPreview: (id: number) => Promise<{ data: TPreview }>;
  destroy: (id: number) => Promise<unknown>;
  toLines: (preview: TPreview) => DeletePreviewLine[];
  /** Where to send the browser once the record is gone. */
  redirectTo: string;
}

/**
 * Delete flow for the admin wizards: fetch the preview when the dialog opens,
 * then destroy on confirm.
 *
 * The preview is fetched on open rather than up front because it is only ever
 * needed at that moment, and it must reflect the record as it stands — what
 * survives a delete (an established split sheet, a track another release holds)
 * can change between page load and the click.
 */
export function useRecordDelete<TPreview>({
  recordId,
  enabled,
  fetchPreview,
  destroy,
  toLines,
  redirectTo,
}: Options<TPreview>) {
  const [open, setOpen] = useState(false);
  const [lines, setLines] = useState<DeletePreviewLine[] | null>(null);
  const [busy, setBusy] = useState(false);

  const openDelete = useCallback(async () => {
    if (!enabled || !recordId) return;

    setLines(null);
    setOpen(true);

    try {
      const result = await fetchPreview(recordId);
      setLines(toLines(result.data));
    } catch {
      // An empty list still blocks the confirm button, so a failed preview
      // cannot become an unconfirmed delete.
      setLines([]);
      notify('error', t('Could not check what this would remove.'));
    }
  }, [enabled, recordId, fetchPreview, toLines]);

  const confirmDelete = useCallback(async () => {
    if (!recordId) return;

    setBusy(true);
    try {
      await destroy(recordId);
      notify('success', t('Deleted.'));
      window.location.href = redirectTo;
    } catch {
      notify('error', t('Could not delete this record.'));
      setBusy(false);
    }
  }, [recordId, destroy, redirectTo]);

  return { open, setOpen, lines, busy, openDelete, confirmDelete };
}
