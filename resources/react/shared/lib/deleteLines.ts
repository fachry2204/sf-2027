import type { DeletePreviewLine } from '../components/DeleteConfirmModal';
import type { PublishingDeletePreview } from '../api/publishingApi';
import type { ReleaseDeletePreview } from '../api/releaseApi';
import { t } from './i18n';

/**
 * What a publishing delete destroys, and what outlives it.
 *
 * The "kept" line is the point: an established split sheet SURVIVES the delete
 * and keeps deciding who gets paid. That is the most misunderstood part of this
 * feature, so the dialog states it rather than leaving staff to infer it.
 */
export function publishingDeleteLines(p: PublishingDeletePreview): DeletePreviewLine[] {
  const lines: DeletePreviewLine[] = [];

  if (p.rounds > 0) {
    lines.push({ text: p.rounds === 1
        ? t(':count signing attempt removed', { count: p.rounds })
        : t(':count signing attempts removed', { count: p.rounds }), tone: 'destroy' });
  }

  if (p.signatures > 0) {
    lines.push({ text: p.signatures === 1
        ? t(':count signature removed', { count: p.signatures })
        : t(':count signatures removed', { count: p.signatures }), tone: 'destroy' });
  }

  if (p.sheet) {
    lines.push(
      p.sheet.outcome === 'kept'
        ? { text: t('Split sheet :reference is kept, with its signed record', { reference: p.sheet.reference }), tone: 'keep' }
        : { text: t('Split sheet :reference is unlocked and stays editable', { reference: p.sheet.reference }), tone: 'keep' },
    );
  }

  return lines;
}

/** What a release delete destroys, and which tracks other records keep alive. */
export function releaseDeleteLines(p: ReleaseDeletePreview): DeletePreviewLine[] {
  const lines: DeletePreviewLine[] = [];

  if (p.tracks_deleted.length > 0) {
    lines.push({
      text: p.tracks_deleted.length === 1
        ? t(':count track deleted: :titles', { count: 1, titles: p.tracks_deleted.join(', ') })
        : t(':count tracks deleted: :titles', { count: p.tracks_deleted.length, titles: p.tracks_deleted.join(', ') }),
      tone: 'destroy',
    });
  }

  if (p.files > 0) {
    lines.push({ text: p.files === 1
        ? t(':count file removed', { count: p.files })
        : t(':count files removed', { count: p.files }), tone: 'destroy' });
  }

  if (p.tracks_kept > 0) {
    lines.push({
      text: p.tracks_kept === 1
        ? t(':count track is kept — still used by another release or request', { count: p.tracks_kept })
        : t(':count tracks are kept — still used by another release or request', { count: p.tracks_kept }),
      tone: 'keep',
    });
  }

  return lines;
}
