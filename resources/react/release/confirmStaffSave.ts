import { askYesNo, notify } from '../shared/lib/toast';
import { t } from '../shared/lib/i18n';
import type { ReleaseData } from './types/release';
import { validateDraft, validateSubmit } from './validation';

/** Staff may save an incomplete release, but are asked first. */
export async function confirmStaffSave(data: ReleaseData): Promise<boolean> {
  // The server refuses these on any save, so asking "save anyway?" would be a false promise.
  const blocking = validateDraft(data).issues;
  const incomplete = validateSubmit(data).issues;
  const needed = [...new Set(incomplete.map((issue) => issue.message))];
  if (blocking.length > 0) {
    // Only the title blocks; listing every other gap here reads as if all of them did.
    notify('warning', blocking.map((issue) => issue.message).join(' '), {
      title: t('Cannot save yet'),
      hint: t('Only the release title is required. Once it is filled in, you can save even if other items are still empty.'),
    });
    return false;
  }

  return askYesNo(
    t('Save this release?'),
    needed.length > 0
      ? t('There are :count item(s) still to be filled in. Continue saving?', { count: needed.length })
      : t('Everything looks complete. Continue saving?'),
    needed,
  );
}
