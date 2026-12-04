import React, { useEffect, useState } from 'react';
import { Lock, TriangleAlert } from 'lucide-react';
import { SongwriterManager } from './SongwriterManager';
import { useBootstrap } from '../context/BootstrapContext';
import type { Source, Songwriter, SplitSheetSummary } from '../types/common';
import { SplitSheetBreakdown } from './SplitSheetBreakdown';
import { SplitSheetMembersTable } from './SplitSheetMembersTable';
import { SearchablePicker } from './SearchablePicker';
import { t } from '../lib/i18n';
import { SectionHead } from './SectionHead';

export interface SplitSheetPickerProps {
  // Where does this picker is used. Determine editable & selectable
  source: Source;

  // Title of the split sheet
  title: string;

  // Track ID of current edited track
  trackId?: number | null;

  // List of available split sheets
  splitSheets: SplitSheetSummary[];

  // Determine to show spinner
  splitSheetsLoading: boolean;

  // Selected sheet id, or null for "new split sheet".
  selectedSplitSheetId: number | null;

  // Selected split sheet content
  selectedSplitSheet: SplitSheetSummary | null;

  // Manual roster; used only for the editable "new split sheet" / open-sheet modes.
  songwriters: Songwriter[];

  // Put the requestor as the first songwriter
  requireOwnerFirst?: boolean;

  // Allow editing from the form
  allowSheetEditing?: boolean;

  // Restrict editable songwriter roles to composer (instrumental tracks).
  instrumental?: boolean;

  // Lock the picker to the selected sheet (hide mode radios + searchable picker).
  lockSheet?: boolean;

  // Allow the "Create New Split Sheet" mode.
  allowCreateNew?: boolean;

  /**
   * The red "held by another request" banner. Off for staff, where the panel
   * around this one states the hold accurately — and where the generic reason
   * is often false, because the request being edited is usually the one
   * holding the sheet.
   */
  showLockAlert?: boolean;

  // The radio choice, kept by the caller so it survives the wizard unmounting this step
  initialExisting?: boolean;
  onModeChange?: (existing: boolean) => void;

  // Method run when existing split sheet is selected
  onSelectSplitSheet: (sheetId: number | null) => void;

  // Method run when songwriters are changed
  onChangeSongwriters: (songwriters: Songwriter[]) => void;

  // Method run to get scoped errors
  scopedErrors: (prefix: string) => Record<string, string[]>;
}

export const SplitSheetPicker: React.FC<SplitSheetPickerProps> = ({
  source,
  title,
  trackId,
  splitSheets,
  splitSheetsLoading,
  selectedSplitSheet,
  selectedSplitSheetId,
  requireOwnerFirst = true,
  allowSheetEditing = true,
  instrumental = false,
  lockSheet = false,
  allowCreateNew = true,
  showLockAlert = true,
  songwriters,
  initialExisting = false,
  onModeChange,
  onSelectSplitSheet,
  onChangeSongwriters,
  scopedErrors,
}) => {
  const { currentUser, songwriterRoles } = useBootstrap();
  const roleLabel = (role: string) => songwriterRoles.find((r) => r.id === role)?.name ?? role;
  const editableRoles = instrumental
    ? songwriterRoles.filter((r) => r.id === 'composer')
    : songwriterRoles;

  // Determine whether the selected split sheet is editable or not
  const isEditable = (s: SplitSheetSummary) => {

    // For release, only allow edit if the split sheet is created from this track and still open
    if (source === 'release') {
      return allowSheetEditing && trackId === s.trackId && s.state === 'open';
    }

    // For publishing, only allow edit if the backend flags it as editable
    else if (source === 'publishing') {
      return allowSheetEditing && s.editable;
    }

    return false;
  }

  // Determine whether the split sheet is usable
  const isSelectable = (s: SplitSheetSummary) => {
    if (source === 'release') {

      // For release, split sheet is selectable if state is in ready or established, or it is created through this track
      if (trackId === s.trackId) return true;
      else return s.state !== 'open';
    }

    // Publishing only allow sheets the backend flags as selectable, and never
    // one currently held by a signing round.
    else if (source === 'publishing') {
      return s.selectable && !s.locked;
    }

    return false;
  }

  const [isExisting, setIsExisting] = useState(selectedSplitSheetId ? true : initialExisting);

  // useState reads its argument on the FIRST render only. The admin form mounts
  // this picker while the bootstrap is still loading, so selectedSplitSheetId is
  // null then — "Create New" stayed checked on a request that already has a
  // sheet. Follow the prop once it arrives.
  //
  // One-way on purpose: choosing "Create New" sets the id to null, and this must
  // not drag the radio back to existing.
  useEffect(() => {
    if (selectedSplitSheetId) {
      setIsExisting(true);
    }
  }, [selectedSplitSheetId]);

  // lockSheet and disabled create-new both force the existing-sheet path.
  const useExisting = lockSheet || !allowCreateNew || isExisting;

  /**
   * What the read-only view shows.
   *
   * `songwriters` is the roster IN PLAY: for a submitted request the payload
   * falls back to the current round's signees, because submit() clears the draft
   * JSON and the signees become the live list. `selectedSplitSheet.members` is
   * the STORED sheet, which stays at its pre-signing state until approval
   * rebuilds it from those signees.
   *
   * Rendering the stored sheet meant a request under review displayed a roster
   * nobody was signing. Where the two agree — a new request reusing an
   * established sheet, where selectSplitSheet copied the members across — this
   * changes nothing.
   */
  const displayedMembers = songwriters.length > 0
    ? songwriters
    : (selectedSplitSheet?.members ?? []);

  const MODES = [
    { existing: false, label: t('Create New Split Sheet') },
    { existing: true, label: t('Select Existing Split Sheet') },
  ];

  const displaySongwriterManager = (
    <SongwriterManager
      source={source}
      songwriters={songwriters}
      onChange={onChangeSongwriters}
      roleOptions={editableRoles}
      defaultRole={instrumental ? 'composer' : 'author'}
      instrumental={instrumental}
      currentUser={currentUser}
      requireOwnerFirst={requireOwnerFirst}
      errors={scopedErrors('songwriters')}
    />
  )

  return (
    <div className="card">
      <div className='card-body'>
        <div className="d-flex align-items-center justify-content-between mb-3">
          <SectionHead icon="pencil" title={title} />
        </div>

        {/* Mode radios — mirrors TrackForm's SOURCE_MODES: driven by selectedSplitSheetId. */}
        {!lockSheet && (
          <div className="d-flex gap-4 mb-3">
            {MODES.map(({ existing, label }) => {
              const disabled = !existing && !allowCreateNew;
              return (
                <div className="form-check" key={label}>
                  <input
                    type="radio"
                    id={`sheet-source-${existing}`}
                    className="form-check-input"
                    checked={isExisting === existing}
                    disabled={disabled}
                    onChange={() => {
                      onModeChange?.(existing);
                      if (!existing) {
                        setIsExisting(false)
                        onSelectSplitSheet(null);
                      }
                      else {
                        setIsExisting(true)
                      }
                    }}
                  />
                  <label className="form-check-label fw-bold small" htmlFor={`sheet-source-${existing}`}>
                    {label}
                  </label>
                </div>
              );
            })}
          </div>
        )}

        {/* Use existing split sheet, display split sheet selector */}
        {useExisting && !lockSheet && (
          <>
            {source == 'publishing' && (
              <div className='p-3 rounded flex-fill d-flex align-items-center justify-content-between border bg-warning bg-opacity-10 border-warning text-warning mb-3'>
                <div className="d-flex align-items-center gap-2 fw-bold small">
                  <TriangleAlert size={18}/>
                  {t('Changes to this list are applied to the split sheet only after every songwriter has signed.')}
                </div>            
              </div>
            )}
            <SearchablePicker<SplitSheetSummary>
              items={splitSheets}
              loading={splitSheetsLoading}
              getKey={(s) => s.id}
              getLabel={(s) => s.title}
              getSearchText={(s) => [s.reference, s.iswc].filter(Boolean).join(' ')}
              value={selectedSplitSheet}
              isDisabled={(s) => !isSelectable(s)}
              onSelect={(s) => onSelectSplitSheet(s.id)}
              placeholder={t('Select an existing split sheet…')}
              searchPlaceholder={t('Search by sheet name, internal number, or ISRC…')}
              emptyMessage={t('No split sheets match your search.')}
              renderOption={(sheet) => (
                <div className="d-flex align-items-start gap-2">
                  <div className="flex-grow-1">

                    {/* Main identity */}
                    <h6 className="fw-bold small mb-1">
                      {sheet.label}
                    </h6>

                    {/* Metadata */}
                    <div className="text-muted small mb-1">
                      {sheet.primaryArtist && (
                        <span>{sheet.primaryArtist}</span>
                      )}

                      {sheet.reference && (
                        <span className="ms-2">
                          {t('Ref: :reference', { reference: sheet.reference })}
                        </span>
                      )}

                      {sheet.iswc && (
                        <span className="ms-2">
                          ISWC: {sheet.iswc}
                        </span>
                      )}
                    </div>

                    {/* Status */}
                    <div className="d-flex flex-wrap gap-1">
                      {sheet.selectable ? (
                        <span className="badge text-bg-success">
                          {t('Available')}
                        </span>
                      ) : (
                        <span className="badge text-bg-danger">
                          {t('Unavailable')}
                        </span>
                      )}

                      {sheet.editable && (
                        <span className="badge text-bg-success">
                          {t('Editable')}
                        </span>
                      )}

                      {sheet.isMember && (
                        <span className="badge text-bg-primary">
                          {t('Member')}
                        </span>
                      )}

                      {!sheet.isMember && (
                        <span className="badge text-bg-secondary">
                          {t('Not a member')}
                        </span>
                      )}

                      {sheet.locked && (
                        <span className="badge text-bg-warning">
                          {t('Locked')}
                        </span>
                      )}

                      {!sheet.editable && (
                        <span className="badge text-bg-secondary">
                          {t('Read-only')}
                        </span>
                      )}
                    </div>

                    {/* Lock reason */}
                    {sheet.locked && sheet.reason && (
                      <div className="text-muted small mt-1">
                        <strong>{t('Lock reason:')}</strong> {sheet.reason}
                      </div>
                    )}
                  </div>
                </div>
              )}
            />

            {splitSheetsLoading ? (
              <div className="d-flex align-items-center gap-2 text-muted py-2">
                <span className="spinner-border spinner-border-sm" role="status" aria-hidden="true" />
                <span className="small">{t('Loading split sheets…')}</span>
              </div>
            ) : splitSheets.length === 0 ? (
              <div className="alert alert-info mb-0">
                <p className="fw-bold mb-1">{t('No existing split sheets available')}</p>
                <p className="mb-0 small">{t('The split below will be created with this request.')}</p>
              </div>
            ) : null}
          </>
        )}

        {/* Display the content of existing split sheet */}
        <div className="d-flex flex-column gap-3">
          {useExisting ? (
            selectedSplitSheet ? (
              <>
                {selectedSplitSheet.locked && (
                  <div className="alert alert-info d-flex align-items-center gap-2 py-2 small mb-0">
                    <Lock size={16} />
                    <span>
                      {selectedSplitSheet.reason ?? t('This split sheet is in a signing round.')} {t('You can submit once it is finished.')}
                    </span>
                  </div>
                )}

                {showLockAlert && !isSelectable(selectedSplitSheet) && (
                  <div className="alert alert-danger d-flex align-items-center gap-2 py-2 small mb-0">
                    <Lock size={16} />
                    <span>{selectedSplitSheet.reason ?? t('This sheet is currently held by another request.')}</span>
                  </div>
                )}

                {!isEditable(selectedSplitSheet) ? (
                  <>
                    <SplitSheetBreakdown
                      members={displayedMembers}
                      reference={selectedSplitSheet.reference}
                      roleLabel={roleLabel}
                    />
                    <div className="alert alert-secondary d-flex align-items-center gap-2 py-2 small mb-0">
                      <Lock size={16} />
                      <span>
                        {selectedSplitSheet.state === 'established'
                          ? t('This split sheet is established — already agreed and signed, so it cannot be changed.')
                          : (selectedSplitSheet.reason ?? t('This split sheet cannot be edited.'))}
                      </span>
                    </div>
                    <SplitSheetMembersTable members={displayedMembers} roleLabel={roleLabel} />
                  </>
                ) : displaySongwriterManager}
              </>
            ) : (
              lockSheet ? (
                <p className="text-muted small mb-0">{t('No split sheet selected.')}</p>
              ) : null
            )
          ) : displaySongwriterManager}
        </div>
      </div>
    </div>
  );
};
