import React, { useCallback, useEffect, useRef, useState } from 'react';
import { PUBLISHING_STATUSES, type PublishingStatusValue } from '../../../shared/types/common';
import { AdminAssignmentFields } from '../../../shared/components/AdminAssignmentFields';
import { DeleteConfirmModal } from '../../../shared/components/DeleteConfirmModal';
import { useRecordDelete } from '../../../shared/hooks/useRecordDelete';
import { publishingDeleteLines } from '../../../shared/lib/deleteLines';
import { destroyPublishing, fetchPublishingDeletePreview } from '../../../shared/api/publishingApi';
import type { PublishingFormResponse } from '../../../shared/api/publishingApi';
import { BootstrapProvider } from '../../../shared/context/BootstrapContext';
import { useFieldErrors } from '../../../shared/hooks/useFieldErrors';
import { useFormBootstrap } from '../../../shared/hooks/useFormBootstrap';
import { usePublishingDraft } from '../../../shared/hooks/usePublishingDraft';
import { useUnsavedChanges } from '../../../shared/hooks/useUnsavedChanges';
import type { TrackMetadata } from '../../types/publishing';
import { usePublishingForm } from '../../usePublishingForm';
import { Step1DataSource } from './Step1DataSource';
import { AdminSplitSheetPanel } from './AdminSplitSheetPanel';
import { AdminPostTermTerms } from './AdminPostTermTerms';
import { AdminDataSource } from './AdminDataSource';
import { t } from '../../../shared/lib/i18n';

/**
 * The staff form for a publishing request.
 *
 * Flat, not a wizard. AdminPublishingRequest accepts every field as nullable
 * and returns an empty after() — the server's position is that staff edits are
 * unrestricted and publishing_histories, not validation, is the control. The
 * customer wizard's gates (isStep1Complete, acceptTerms, rosterIssues,
 * availability) contradicted that by making a correction impossible to save, so
 * here they are surfaced as warnings and nothing blocks the Save button.
 *
 * One Save, no draft. PublishingSessionController::persist() already saves as
 * 'draft' internally and then applies the chosen status as a raw write, so a
 * single button covers both. The customer wizard's Save Draft sent
 * status:'draft' unconditionally, which silently demoted finished requests —
 * dropping the button removes that bug with it.
 */
export const AdminPublishingForm: React.FC<{ recordId?: number | null }> = ({ recordId = null }) => {
  const [ownerProfileId, setOwnerProfileId] = useState<number | null>(null);

  const { bootstrap, form } = useFormBootstrap<PublishingFormResponse>(
    'publishing', recordId, undefined, 'admin', ownerProfileId,
  );
  const { saving, submitting, submit } = usePublishingDraft(recordId, 'admin');
  const errors = useFieldErrors();
  const isNavigatingRef = useRef(false);

  const {
    formData, patch, dirty, setDirty,
    splitSheets, splitSheetsLoading, catalogTracks,
    availabilityIssue, submitIssues,
    selectRecording, changeDataSource, changeProfile, hasCustomerData,
    selectSplitSheet, buildPayload,
  } = usePublishingForm(form, bootstrap.currentUser, { ignoreSheetLock: true, scope: 'admin' });

  const {
    open: deleteOpen, setOpen: setDeleteOpen, lines: deleteLines,
    busy: deleting, openDelete, confirmDelete,
  } = useRecordDelete({
    recordId,
    enabled: true,
    fetchPreview: fetchPublishingDeletePreview,
    destroy: destroyPublishing,
    toLines: publishingDeleteLines,
    redirectTo: '/admin/publishing',
  });

  // Keep the bootstrap's owner in step with the form's.
  useEffect(() => {
    if (formData.profileId !== ownerProfileId) setOwnerProfileId(formData.profileId);
  }, [formData.profileId, ownerProfileId]);

  useUnsavedChanges(dirty, isNavigatingRef);

  const handleSave = useCallback(async () => {
    errors.clear();
    try {
      const result = await submit(buildPayload, formData.status);
      setDirty(false);

      // A new record needs its own URL; an edit stays put, because a flat form
      // is a place staff return to, not a funnel they exit.
      if (!recordId) {
        isNavigatingRef.current = true;
        window.location.href = `/v2/admin/publishing/${result.id}/edit`;
      }
    } catch (e) {
      errors.capture(e);
    }
  }, [submit, buildPayload, errors, setDirty, recordId, formData.status]);

  // Draft parks anything; above it the server applies the customer's own rules,
  // judged against the owner. Showing these as mere warnings there would promise
  // a save that is about to be refused.
  const blocking = formData.status !== 'draft';
  const issues = [
    ...(availabilityIssue ? [availabilityIssue] : []),
    ...submitIssues,
  ];

  return (
    <BootstrapProvider value={bootstrap}>
      <div className="container-lg py-3 pb-5">
        <div className="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
          <div>
            <nav aria-label={t('breadcrumb')}>
              <ol className="breadcrumb mb-0 p-0">
                <li className="breadcrumb-item"><a href="/v2/admin/publishing">{t('All Publishing')}</a></li>
                <li className="breadcrumb-item active" aria-current="page">
                  {recordId && (
                    <a href={"/v2/admin/publishing/" + recordId}>{t('View Publishing Request')}</a>
                  )}
                </li>
              </ol>
            </nav>
            <h1 className="h3 fw-bold m-0">
              {recordId ? t('Edit Publishing Request') : t('New Publishing Request')}
            </h1>
          </div>

          {!bootstrap.loading && !bootstrap.error && (
            <div className="d-flex align-items-center gap-2">
              {recordId && (
                <button type="button" onClick={openDelete} disabled={deleting}
                  className="btn btn-outline-danger btn-sm">{t('Delete')}</button>
              )}
              <button type="button" onClick={handleSave} disabled={saving || submitting}
                className="btn btn-primary btn-sm d-flex align-items-center gap-2">
                {submitting && <span className="spinner-border spinner-border-sm" role="status" aria-hidden="true" />}
                <span>{submitting ? t('Saving…') : t('Save')}</span>
              </button>
            </div>
          )}
        </div>

        {!bootstrap.loading && !bootstrap.error && (
          <div className="alert alert-secondary py-2 small">
            <strong className="d-block">{t('Administrative override')}</strong>
            {/* i18n: split around <strong> (the status value "draft" stays untranslated) */}
            {t('You can edit any field at any status, and the record is saved as the customer rather than as you.')}{' '}
            {t('Above|status')} <strong>draft</strong>{' '}
            {t("the customer's own rules apply. Everything here is recorded against your account and cannot be edited or removed afterwards.")}
          </div>
        )}

        <DeleteConfirmModal
          open={deleteOpen}
          title={formData.metadata.title || t('this request')}
          lines={deleteLines}
          busy={deleting}
          onCancel={() => setDeleteOpen(false)}
          onConfirm={confirmDelete}
        />

        {bootstrap.loading && (
          <div className="d-flex align-items-center gap-2 text-muted py-3">
            <span className="spinner-border spinner-border-sm" role="status" aria-hidden="true" />
            <span className="small">{t('Loading form…')}</span>
          </div>
        )}

        {bootstrap.error && <div className="alert alert-warning py-2 small">{bootstrap.error}</div>}
        {errors.message && <div className="alert alert-danger py-2 small">{errors.message}</div>}

        {issues.length > 0 && (
          <div className={`alert ${blocking ? 'alert-danger' : 'alert-warning'} py-2 small`}>
            <strong className="d-block">
              {blocking ? t('These will be rejected on save') : t('Worth checking before you save')}
            </strong>
            <ul className="mb-0 ps-3">{issues.map((w) => <li key={w}>{w}</li>)}</ul>
          </div>
        )}

        {!bootstrap.loading && !bootstrap.error && (
          <div className="d-flex flex-column">
            <AdminAssignmentFields
              sharedRecordingCount={form?.publishing?.publishing_track_shared_count ?? 0}
              profileId={formData.profileId}
              onProfileChange={changeProfile}
              hasCustomerData={hasCustomerData}
              status={formData.status}
              statuses={PUBLISHING_STATUSES}
              onStatusChange={(status) => patch({ status: status as PublishingStatusValue })}
              fieldError={errors.fieldError}
              ownerLocked={recordId !== null}
            />

            <AdminDataSource
              formData={formData}
              catalogTracks={catalogTracks}
              splitSheets={splitSheets}
              splitSheetsLoading={splitSheetsLoading}
              onChangeDataSource={changeDataSource}
              onSelectRecording={selectRecording}
              onSelectSplitSheet={selectSplitSheet}
              onUpdateMetadata={(p: Partial<TrackMetadata>) =>
                patch({ metadata: { ...formData.metadata, ...p } })}
              fieldError={errors.fieldError}
            />

            <AdminSplitSheetPanel
              formData={formData}
              splitSheets={splitSheets}
              splitSheetsLoading={splitSheetsLoading}
              onSelectSplitSheet={selectSplitSheet}
              onChangeSongwriters={(songwriters) => patch({ songwriters })}
              scopedErrors={errors.scopedErrors}
            />

            <AdminPostTermTerms
              formData={formData}
              onUpdate={patch}
              fieldError={errors.fieldError}
            />
          </div>
        )}
      </div>
    </BootstrapProvider>
  );
};
