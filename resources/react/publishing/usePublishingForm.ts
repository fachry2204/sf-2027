import { useCallback, useEffect, useMemo, useState } from 'react';
import type { PublishingFormResponse, PublishingPayload } from '../shared/api/publishingApi';
import { getAvailableTracks } from '../shared/api/releaseApi';
import { rosterIssues, seedOwnerRow } from '../shared/components/SongwriterManager';
import { useSplitSheets } from '../shared/hooks/useSplitSheets';
import type { CurrentUser, Scope, Songwriter, TrackSummary } from '../shared/types/common';
import { emptyMetadata, type DataSourceType, type PublishingFormData } from './types/publishing';
import { applyTrack, hydrateFormData, initialFormData, trackMetadata } from './hydrate';
import { trackUnavailableReason } from './trackAvailability';
import { t } from '../shared/lib/i18n';
import { isValidInstagramUrl, SPOTIFY_LINK_PREFIX, isValidUrl } from '../shared/lib/url';

// A stable empty array — used as the fallback so effect/memo deps do not churn
// on every render when the form has not loaded yet.
const EMPTY_IDS: number[] = [];

/**
 * Form state for the publishing wizard: hydration, catalog selection, split sheet
 * loading and payload assembly.
 *
 * Separated from the component so the wizard renders and this decides. All of it
 * used to live inline in JSX.
 */
export interface PublishingFormOptions {
  /**
   * Admin form only. A held sheet does not block a staff save — the lock is
   * checked in submit(), which the admin path never calls; persist() goes
   * through save() and guardOwnership, neither of which looks at it. Surfacing
   * it as an availability issue told staff a save would fail when it would not,
   * and the customer wording ("you can submit once it is finished") is written
   * for someone who is submitting.
   */
  ignoreSheetLock?: boolean;
  /**
   * Which route group the track and split-sheet pickers hit. The customer
   * wizard passes 'customer'; the staff form passes 'admin'.
   */
  scope?: Scope;
}

export function usePublishingForm(
  form: PublishingFormResponse | null,
  currentUser: CurrentUser | null,
  { ignoreSheetLock = false, scope = 'customer' }: PublishingFormOptions = {},
) {
  const [formData, setFormData] = useState<PublishingFormData>(initialFormData);
  const [dirty, setDirty] = useState(false);
  const requestedTrackIds = form?.requestedTrackIds ?? EMPTY_IDS;

  const patch = useCallback((updates: Partial<PublishingFormData>) => {
    setFormData((prev) => ({ ...prev, ...updates }));
    setDirty(true);
  }, []);

  /* Hydration ------------------------------------------------------------- */

  useEffect(() => {
    if (!form?.publishing) return;
    setFormData(hydrateFormData(form.publishing));
    setDirty(false);
  }, [form]);

  // StorePublishingRequest::after() requires songwriter #1 to match the account
  // on name, email and ktp_num, so an empty roster guarantees rejection.
  useEffect(() => {
    if (!currentUser) return;
    setFormData((prev) =>
      prev.songwriters.length === 0 ? { ...prev, songwriters: [seedOwnerRow(currentUser)] } : prev,
    );
  }, [currentUser]);

  // Split sheets are always the membership-scoped list. The track-specific view
  // is derived below by matching a selected track against a sheet's recordings.
  // In admin scope every picker must follow the customer the record is being
  // built for, not the staff member operating the form.
  const ownerProfileId = formData.profileId;

  const { splitSheets, splitSheetsLoading } = useSplitSheets({ mode: 'sheet', scope, profileId: ownerProfileId });

  const selectableSplitSheets = useMemo(
    () => splitSheets,
    [splitSheets],
  );

  // Flat catalog reused by the "existing track" picker (mirrors the release wizard).
  const [catalogTracks, setCatalogTracks] = useState<TrackSummary[]>([]);
  useEffect(() => {
    let cancelled = false;
    getAvailableTracks(scope, ownerProfileId)
      .then((tracks) => {
        if (!cancelled) setCatalogTracks(tracks);
      })
      .catch(() => setCatalogTracks([]));
    return () => {
      cancelled = true;
    };
  }, [ownerProfileId]);

  /* Selection ------------------------------------------------------------- */

  // Tracks reachable from either entry point: the catalog, or the recordings
  // attached to a split sheet when the user starts from an established split.
  const allTracks = useMemo(
    () => [
      ...catalogTracks,
      ...selectableSplitSheets.flatMap((s) => s.associatedTracks ?? []),
    ],
    [catalogTracks, selectableSplitSheets],
  );

  // Self-heal a hydrated edit. When the user picked an existing track that came
  // with a split sheet, selectRecording() sets splitSheetId + members from it.
  // On hydration the form only mirrors the saved record — which may hold a null
  // split_sheet_id even though the track carries one — so the Step 1 gate (which
  // requires both trackId and splitSheetId for existing_release) stays closed and
  // Next is disabled until the track is re-picked. Once the catalog is loaded,
  // resolve the track's own sheet the same way a live selection would.
  useEffect(() => {
    if (formData.dataSource !== 'existing_release') return;
    if (formData.trackId == null || formData.splitSheetId != null) return;

    const track = catalogTracks.find((item) => item.id === formData.trackId);
    if (!track?.splitSheet) return;

    setFormData((prev) => {
      if (prev.dataSource !== 'existing_release' || prev.splitSheetId != null) return prev;
      return {
        ...prev,
        splitSheetId: track.splitSheet!.id,
        songwriters: track.splitSheet!.members,
      };
    });
  }, [formData.dataSource, formData.trackId, formData.splitSheetId, catalogTracks]);

  const selectRecording = useCallback(
    (track: TrackSummary) => {
      if (trackUnavailableReason(track, requestedTrackIds) !== null) return;

      // The two source tables number independently, so which id is set depends
      // on where the entry came from. They are mutually exclusive.
      const ids = track.kind === 'publishing_track'
        ? { trackId: null, publishingTrackId: track.id }
        : { trackId: track.id, publishingTrackId: null };

      setFormData((prev) => {
        // Sheet-first: the sheet's roster is authoritative; only copy metadata.
        if (prev.dataSource === 'established_split') {
          return { ...prev, ...ids, metadata: trackMetadata(track) };
        }

        const next = { ...prev, ...ids, ...applyTrack(track, prev.songwriters) };

        // A catalog track may already be tied to a split sheet — reuse it so
        // Step 2 treats this as an existing split rather than an empty list.
        if (track.splitSheet) {
          next.splitSheetId = track.splitSheet.id;
          next.songwriters = track.splitSheet.members;
        }

        return next;
      });
      setDirty(true);
    },
    [selectableSplitSheets, applyTrack, requestedTrackIds],
  );

  /**
   * Reassign the record to a different customer, discarding everything scoped to
   * the previous one.
   *
   * A track, release or split sheet belongs to the customer it was picked from.
   * Carrying those across a reassignment would build B's request out of A's
   * material — the server refuses it (guardOwnership), but only at save time,
   * after the whole form has been filled in. The status is kept because it is
   * a property of the request, not of the customer.
   */
  const changeProfile = useCallback(
    (profileId: number) => {
      setFormData((prev) => ({ ...initialFormData(), profileId, status: prev.status }));
      setDirty(true);
    },
    [],
  );

  /** True when the form holds material belonging to the current customer. */
  const hasCustomerData = useMemo(
    () => formData.trackId !== null || formData.splitSheetId !== null || formData.releaseId !== null,
    [formData.trackId, formData.splitSheetId, formData.releaseId],
  );

  const changeDataSource = useCallback(
    (dataSource: DataSourceType) => {
      // Each source owns different selections; reset them all so switching
      // never leaks a stale picker value from the previous option.
      patch({
        dataSource,
        releaseId: null,
        trackId: null,
        publishingTrackId: null,
        splitSheetId: null,
        metadata: emptyMetadata(),
      });
    },
    [patch],
  );

  /**
   * Roster the user was building before loading a sheet, so switching back to
   * "new split sheet" does not silently discard their work.
   */
  const [ownRoster, setOwnRoster] = useState<Songwriter[] | null>(null);

  const selectSplitSheet = useCallback(
    (sheetId: number | null) => {
      // null means "new split sheet" — restore what they had, or reseed the owner.
      if (sheetId === null) {
        patch({
          splitSheetId: null,
          songwriters: ownRoster ?? (currentUser ? [seedOwnerRow(currentUser)] : []),
        });
        setOwnRoster(null);
        return;
      }

      const sheet = selectableSplitSheets.find((s) => s.id === sheetId);
      if (!sheet?.selectable) return;

      // Keep the in-progress roster aside before the sheet's members replace it.
      if (formData.splitSheetId === null) setOwnRoster(formData.songwriters);

      // Sheet-first (option A): the track is picked from the sheet's own recordings,
      // so a track that does not belong to the new sheet is cleared. Options B and C
      // pick the track first and the sheet in Step 2 — any sheet may back it there,
      // so the track stays.
      const selectedKey = formData.publishingTrackId != null
        ? `publishing_track:${formData.publishingTrackId}`
        : formData.trackId != null ? `track:${formData.trackId}` : null;

      const keepsTrack =
        formData.dataSource !== 'established_split' ||
        selectedKey === null ||
        (sheet.associatedTracks ?? []).some((track) => `${track.kind}:${track.id}` === selectedKey);

      patch({
        splitSheetId: sheetId,
        songwriters: sheet.members,
        ...(keepsTrack ? {} : { trackId: null, publishingTrackId: null, metadata: emptyMetadata() }),
      });
    },
    [selectableSplitSheets, patch, formData.dataSource, formData.trackId, formData.publishingTrackId, formData.splitSheetId, formData.songwriters, ownRoster, currentUser],
  );

  const selectedSheet = selectableSplitSheets.find((s) => s.id === formData.splitSheetId) ?? null;

  /**
   * Step 2 is skipped when Step 1 already settled the split.
   *
   * An established sheet has been agreed and signed, so there is nothing to
   * declare and no signing round to start — the user goes straight to review.
   * Only a sheet that came from Step 1 counts: an established sheet picked inside
   * Step 2 must not skip the step the user is standing on.
   */
  const isStep2Skipped = useMemo(() => {
    switch (formData.dataSource) {
      case 'established_split':
        // A: the sheet itself was chosen in Step 1.
        return selectedSheet?.state === 'established';
      case 'existing_release': {
        // B: only while the sheet is still the one the track brought with it.
        const trackSheet = allTracks.find((track) => track.id === formData.trackId)?.splitSheet;
        return trackSheet?.state === 'established' && trackSheet.id === formData.splitSheetId;
      }
      default:
        // C: the sheet can only come from Step 2.
        return false;
    }
  }, [formData.dataSource, formData.trackId, formData.splitSheetId, selectedSheet, allTracks]);

  /** Step 1 Next gate: each source has its own prerequisite. */
  const isStep1Complete = useMemo(() => {
    switch (formData.dataSource) {
      case 'established_split':
        // Either source satisfies it: a sheet may hold catalogue tracks, or
        // recordings described in earlier requests, or both.
        return formData.splitSheetId != null
          && (formData.trackId != null || formData.publishingTrackId != null);
      case 'existing_release':
        return formData.trackId != null && formData.splitSheetId != null;
      case 'manual_entry':
        return true;
    }
  }, [formData.dataSource, formData.splitSheetId, formData.trackId, formData.publishingTrackId]);

  /**
   * Re-checked on every render, so a reopened draft shows when its track or
   * sheet became unavailable after it was saved (locked by a round, established
   * without the user, or removed from their list).
   */
  const availabilityIssue = useMemo((): string | null => {
    if (splitSheetsLoading) return null;

    if (formData.dataSource === 'existing_release' && formData.trackId != null) {
      const track = catalogTracks.find((item) => item.id === formData.trackId);
      const reason = track ? trackUnavailableReason(track, requestedTrackIds, ignoreSheetLock) : null;
      if (reason) return t('The selected track is no longer available: :reason.', { reason });
    }

    if (formData.splitSheetId != null) {
      if (!selectedSheet) return t('The selected split sheet is no longer available to you. Choose another one.');
      if (selectedSheet.locked && ! ignoreSheetLock) return selectedSheet.reason
        ? t(':reason You can submit once it is finished.', { reason: selectedSheet.reason })
        : t('The split sheet is in a signing round. You can submit once it is finished.');
      if (!selectedSheet.selectable) return t('You can no longer use the selected split sheet. Choose another one.');
    }

    return null;
  }, [splitSheetsLoading, formData.dataSource, formData.trackId, formData.splitSheetId, catalogTracks, selectedSheet, requestedTrackIds, ignoreSheetLock]);

  // Composer-only applies only to a list the user writes (a new one, or a sheet
  // they may edit); a sheet used as-is is allowed for now. Mirrors
  // PublishingRequest::restrictsToComposers (#G3).
  const composersOnly = formData.metadata.instrumental && (!selectedSheet || selectedSheet.editable);

  const submitIssues = useMemo(() => {
    // The composer-only carve-out (established sheet used as-is) still holds for
    // the per-row role rule, while the presence checks use the real instrumentality.
    const issues = rosterIssues(formData.songwriters, {
      instrumental: formData.metadata.instrumental,
      enforceComposerRoles: composersOnly,
    });
    // Links are typed only on manual entry; mirrors StorePublishingRequest's url rules.
    if (formData.dataSource === 'manual_entry') {
      const { sample, primaryartists } = formData.metadata;
      if (sample.trim() && !isValidUrl(sample)) issues.push(t('Enter a valid Spotify song link.'));
      primaryartists.forEach((artist, i) => {
        if (artist.social.trim() && !isValidInstagramUrl(artist.social)) issues.push(t('Primary artist :number social media link should start with https://instagram.com.', { number: i + 1 }));
        if (artist.spotify.trim() && !(artist.spotify.startsWith(SPOTIFY_LINK_PREFIX) && isValidUrl(artist.spotify))) issues.push(t('Primary artist :number Spotify link should start with https://open.spotify.com.', { number: i + 1 }));
      });
    }
    return issues;
  }, [formData.songwriters, formData.dataSource, formData.metadata, composersOnly]);

  /* Payload --------------------------------------------------------------- */

  const buildPayload = useCallback(
    (): PublishingPayload => ({
      release_id: formData.releaseId,
      track_id: formData.trackId,
      publishing_track_id: formData.publishingTrackId,
      title: formData.metadata.title,
      other_title: formData.metadata.other_title || undefined,
      sample: formData.metadata.sample || undefined,
      performer:
        formData.metadata.primaryartists.length > 0
          ? formData.metadata.primaryartists.map((a) => a.name).filter(Boolean).join(', ')
          : formData.metadata.performer,
      primaryartists: formData.metadata.primaryartists,
      instrumental: formData.metadata.instrumental,
      duration_minute: formData.metadata.duration_minute,
      duration_second: formData.metadata.duration_second,
      genre: formData.metadata.genre,
      language: formData.metadata.language,
      iswc: formData.metadata.iswc || undefined,
      isrc: formData.metadata.isrc,
      note: formData.note || undefined,
      status: 'draft',
      source: formData.dataSource,
      // Literal 'on' — the rule is string|in:on, so a boolean is rejected.
      accept_terms: formData.acceptTerms ? 'on' : '',
      split_sheet_id: formData.splitSheetId,
      songwriters: formData.songwriters,
      ...(formData.profileId ? { profileid: formData.profileId } : {}),
    }),
    [formData],
  );

  return {
    formData,
    patch,
    dirty,
    setDirty,
    splitSheets: selectableSplitSheets,
    splitSheetsLoading,
    catalogTracks,
    selectedSheet,
    isStep2Skipped,
    isStep1Complete,
    availabilityIssue,
    submitIssues,
    composersOnly,
    selectRecording,
    changeDataSource,
    changeProfile,
    hasCustomerData,
    selectSplitSheet,
    buildPayload,
  };
}
