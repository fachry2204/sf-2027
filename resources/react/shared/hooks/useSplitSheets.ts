import { useCallback, useEffect, useState } from 'react';
import { fetchSplitSheets, fetchTrackSplitSheets } from '../api/publishingApi';
import type { Scope, SplitSheetSummary } from '../types/common';

/**
 * Loads the split sheets offered for a track, in either of the two directions
 * the wizards enter from:
 *
 *   mode: 'sheet' — fetchSplitSheets(): membership-scoped listing, used when the
 *                   user starts from an established split (sheet first, track after).
 *   mode: 'track' — fetchTrackSplitSheets(trackId): sheets attached to a chosen
 *                   track. trackId is required and guaranteed present.
 *
 * The hook only loads sheets and resolves a selected sheet from an id. It holds
 * NO roster state: selecting a sheet is share-by-reference — the caller stores
 * the sheet id and members render from the sheet itself, never copied into the
 * record's own songwriters. Roster staging (publishing draft editing) is the
 * caller's concern, not this hook's.
 */
export function useSplitSheets(
  opts:
    | { mode: 'sheet'; scope?: Scope; profileId?: number | null }
    | { mode: 'track'; trackId: number; profileId?: number | null },
) {
  const [splitSheets, setSplitSheets] = useState<SplitSheetSummary[]>([]);
  const [splitSheetsLoading, setSplitSheetsLoading] = useState(false);

  useEffect(() => {
    let cancelled = false;
    setSplitSheets([]);
    if (opts.mode === 'sheet' && opts.scope === 'admin' && !opts.profileId) {
      setSplitSheetsLoading(false);
      return;
    }
    setSplitSheetsLoading(true);
    const request =
      opts.mode === 'sheet'
        ? fetchSplitSheets(opts.scope, opts.profileId)
        : fetchTrackSplitSheets(opts.trackId);
    request
      .then((sheets) => !cancelled && setSplitSheets(sheets))
      .catch(() => { if (!cancelled) setSplitSheets([]); })
      .finally(() => !cancelled && setSplitSheetsLoading(false));
    return () => {
      cancelled = true;
    };
    // profileId is admin scope: switching customer must refetch, or the picker
    // keeps showing the previous customer's sheets.
  }, [opts.mode, opts.mode === 'track' ? opts.trackId : null, opts.profileId, opts.mode === 'sheet' ? opts.scope : null]);

  /** Resolve the sheet currently selected by the caller's form state. */
  const selectedSheetFor = useCallback(
    (selectedId: number | null) => splitSheets.find((s) => s.id === selectedId) ?? null,
    [splitSheets],
  );

  return { splitSheets, splitSheetsLoading, selectedSheetFor };
}
