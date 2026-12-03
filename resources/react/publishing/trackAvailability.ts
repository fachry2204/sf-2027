import type { TrackSummary } from '../shared/types/common';
import { t } from '../shared/lib/i18n';

/** Why a track cannot be used as a publishing source, or null when it can. */
export function trackUnavailableReason(
  track: TrackSummary,
  requestedTrackIds: readonly number[] = [],
  ignoreSheetLock = false,
): string | null {
  if (requestedTrackIds.includes(track.id)) {
    return t('You already have a publishing request for this track');
  }

  if (track.isInContract) {
    return track.contractDetails
      ? t('Already under contract — :details', { details: track.contractDetails })
      : t('Already under an active publishing contract');
  }

  const sheet = track.splitSheet;
  if (!ignoreSheetLock && sheet?.locked) {
    return sheet.reason ?? t('Split sheet is locked by another request in progress');
  }

  // Same rule the split-sheet pickers obey: the backend's `selectable`.
  // `state` only picks the wording.
  if (sheet && !sheet.selectable) {
    // The wording follows the real state. Saying "established" for every
    // non-open sheet reported a `ready` sheet as established, which made a
    // genuine scoping bug look like data corruption.
    if (sheet.state === 'open') {
      return t('Split sheet is still open');
    }

    return sheet.state === 'established'
      ? t('Not a member of this established split sheet')
      : t('This split sheet is not available to the account holder');
  }

  return null;
}
