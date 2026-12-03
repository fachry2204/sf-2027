import React, { useState } from 'react';
import { SplitSheetPicker } from '../../../shared/components/SplitSheetPicker';
import { useSplitSheetAmendment } from '../../../shared/hooks/useSplitSheetAmendment';
import { SongwriterManager } from '../../../shared/components/SongwriterManager';
import { useBootstrap } from '../../../shared/context/BootstrapContext';
import type { Songwriter, SplitSheetSummary } from '../../../shared/types/common';
import type { PublishingFormData } from '../../types/publishing';
import { SplitSheetAmendmentForm } from './SplitSheetAmendmentForm';
import { t } from '../../../shared/lib/i18n';

export interface AdminSplitSheetPanelProps {
  formData: PublishingFormData;
  splitSheets: SplitSheetSummary[];
  splitSheetsLoading: boolean;
  onSelectSplitSheet: (sheetId: number | null) => void;
  onChangeSongwriters: (songwriters: Songwriter[]) => void;
  scopedErrors: (prefix: string) => Record<string, string[]>;
}

/**
 * The split sheet, for staff.
 *
 * Two distinct writes live here, and conflating them is the bug this panel
 * exists to avoid:
 *
 *   The REQUEST's roster  — saved with the rest of the form, into
 *                           publishings.songwriters. Inert once a sheet is
 *                           established, because the roster is read from the
 *                           sheet at submit.
 *   The SHEET's roster    — its own action, its own endpoint, its own reason.
 *                           The sheet is shared, so this reprices every request
 *                           pointing at it.
 */
export const AdminSplitSheetPanel: React.FC<AdminSplitSheetPanelProps> = ({
  formData,
  splitSheets,
  splitSheetsLoading,
  onSelectSplitSheet,
  onChangeSongwriters,
  scopedErrors,
}) => {
  const { songwriterRoles } = useBootstrap();
  const sheetId = formData.splitSheetId;
  const selectedSheet = splitSheets.find((s) => s.id === sheetId) ?? null;
  const amendment = useSplitSheetAmendment(sheetId, formData.profileId);
  const { usage } = amendment;

  const established = selectedSheet?.state === 'established';

  // What this form is editing, which depends on the sheet, never on the request
  // status:
  //
  //   round in flight  the round's SIGNEES — the roster actually being signed.
  //                    save() routes the roster to the signees.
  //   established      the established sheet, through Amend.
  //   otherwise        the request's own roster, inline in the picker.
  const inFlight = formData.roundInFlight && !established;

  // Approval re-syncs the sheet from the round's signees, so an amendment made
  // while a round is open would be deleted at approval. That is the only gate:
  // state is irrelevant (an amendment records itself whatever the state), and so
  // is ownership — the picker only offers sheets this customer can SEE, so a
  // co-writer's split is a legitimate pick and the server agrees.
  const heldByRound = usage?.locked ?? false;

  // The picker above edits this sheet inline whenever the server says it is
  // editable — ready, unlocked and owned. Offering "Amend sheet" as well put two
  // roster editors on screen writing to DIFFERENT places: the picker's edits the
  // request's roster, this one edits the sheet. Amend is the escape hatch for
  // sheets the picker cannot touch, so it appears only when it cannot.
  const editableInline = selectedSheet?.editable ?? false;
  const canAmend = usage != null && !heldByRound && !editableInline;

  // Not a gate, a warning: repricing someone else's split without noticing is
  // the mistake worth preventing, and the usage list says which requests.
  const belongsToAnother = usage != null && usage.profileid !== formData.profileId;

  const [amending, setAmending] = useState(false);

  // Seeded on open, from what the SHEET currently holds — not from the
  // request's roster, which can differ.
  const open = () => {
    amendment.reset(selectedSheet?.members ?? []);
    setAmending(true);
  };

  const submit = async () => {
    if (await amendment.amend()) setAmending(false);
  };

  return (
    <div className='card'>
      <div className='card-body'>
        {inFlight ? (
          <>
            <div className="alert alert-secondary py-2 small">
              <strong className="d-block">{t('Editing the roster being signed.')}</strong>
              {t("Changes apply to this request's songwriters, not to the stored split sheet — approval writes them to it. Every songwriter on the roster is emailed about the change; no signature is cancelled, so signing links stay live.")}
            </div>

            {/* Not the picker's editable branch: that is gated on the SHEET being
                editable, and the sheet is held while a round runs. What is being
                edited here is the round's roster, which is a different thing. */}
            <SongwriterManager
              source="publishing"
              songwriters={formData.songwriters}
              onChange={onChangeSongwriters}
              roleOptions={songwriterRoles}
              requireOwnerFirst={false}
              currentUser={null}
              instrumental={formData.metadata.instrumental}
              errors={scopedErrors('songwriters')}
            />
          </>
        ) : (
          <SplitSheetPicker
            source="publishing"
            title={t('Split Sheet')}
            splitSheets={splitSheets}
            splitSheetsLoading={splitSheetsLoading}
            selectedSplitSheet={selectedSheet}
            selectedSplitSheetId={sheetId}
            songwriters={formData.songwriters}
            requireOwnerFirst={false}
            allowSheetEditing={!established}
            instrumental={formData.metadata.instrumental}
            lockSheet={formData.dataSource === 'established_split'}
            showLockAlert={false}
            allowCreateNew={formData.dataSource !== 'existing_release'}
            onSelectSplitSheet={onSelectSplitSheet}
            onChangeSongwriters={onChangeSongwriters}
            scopedErrors={scopedErrors}
          />
        )}

        {!inFlight && sheetId != null && usage && (
          <div className="mt-4 border-top p-3">
            <div className="d-flex align-items-center justify-content-between gap-3 flex-wrap">
              <div className="small text-muted">
                {established
                  ? t('This sheet is established. Editing it here changes the split that pays out; what was signed stays on record.')
                  : t('This sheet has not been agreed yet. Editing it here changes its members directly.')}
                {usage.count > 0 && (
                  <span className="d-block">
                    {/* i18n: split around <strong> */}
                    {t('Used by')} <strong>{usage.count}</strong> {usage.count === 1 ? t('request.') : t('requests.')}
                  </span>
                )}
              </div>

              {!amending && !editableInline && (
                <button type="button" className="btn btn-outline-primary btn-sm"
                  disabled={!canAmend} onClick={open}>
                  {t('Amend sheet')}
                </button>
              )}
            </div>

            {belongsToAnother && (
              <div className="alert alert-warning py-2 small mt-2 mb-0">
                {usage.ownerName
                  ? t('This split sheet belongs to :owner. Amending it changes the split for their requests too — the list above shows which.', { owner: usage.ownerName })
                  : t('This split sheet belongs to another customer. Amending it changes the split for their requests too — the list above shows which.')}
              </div>
            )}

            {editableInline && (
              <div className="alert alert-secondary py-2 small mt-2 mb-0">
                {t('This sheet is editable directly in the list above, so there is nothing to amend separately — saving the request writes the roster to it.')}
              </div>
            )}

            {heldByRound && (
              <div className="alert alert-warning py-2 small mt-2 mb-0">
                <strong className="d-block">{t('This sheet cannot be amended while a request holds it.')}</strong>
                {t('A sheet stays held from submission until the request is approved or rejected, including while it waits for a decision. Approval replaces the stored sheet with the roster the songwriters signed — shown above — so a change made here would be discarded.')}
                <span className="d-block mt-1">
                  {t('To change the split: reject the request, amend the sheet, then start signing again.')}
                </span>
              </div>
            )}

            {amending && (
              <SplitSheetAmendmentForm
                usage={usage}
                draft={amendment.draft}
                total={amendment.total}
                reason={amendment.reason}
                saving={amendment.saving}
                error={amendment.error}
                onMembersChange={amendment.setMembers}
                scopedErrors={scopedErrors('members')}
                onReasonChange={amendment.setReason}
                preview={amendment.preview}
                previewing={amendment.previewing}
                onPreview={amendment.requestPreview}
                onBack={amendment.cancelPreview}
                onSubmit={submit}
                onCancel={() => setAmending(false)}
              />
            )}
          </div>
        )}
      </div>
    </div>
  );
};
