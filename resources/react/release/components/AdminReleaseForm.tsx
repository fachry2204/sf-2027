import React, { useCallback, useEffect, useRef, useState } from 'react';
import type { ReleaseFormResponse } from '../../shared/api/releaseApi';
import { destroyRelease, fetchReleaseDeletePreview } from '../../shared/api/releaseApi';
import { DeleteConfirmModal } from '../../shared/components/DeleteConfirmModal';
import { useRecordDelete } from '../../shared/hooks/useRecordDelete';
import { releaseDeleteLines } from '../../shared/lib/deleteLines';
import { AdminAssignmentFields } from '../../shared/components/AdminAssignmentFields';
import { RELEASE_STATUSES } from '../../shared/types/common';
import { BootstrapProvider } from '../../shared/context/BootstrapContext';
import { useFieldErrors } from '../../shared/hooks/useFieldErrors';
import { useFormBootstrap } from '../../shared/hooks/useFormBootstrap';
import { useReleaseDraft } from '../../shared/hooks/useReleaseDraft';
import { useUploadsInFlight } from '../../shared/hooks/useTrackUpload';
import { UploadBlockingModal } from '../../shared/components/UploadBlockingModal';
import { useUnsavedChanges } from '../../shared/hooks/useUnsavedChanges';
import { t } from '../../shared/lib/i18n';
import { buildReleaseFormData } from '../utils';
import { validateDraft } from '../validation';
import { confirmStaffSave } from '../confirmStaffSave';
import { useReleaseForm } from '../useReleaseForm';
import { Step1Type } from './Step1Type';
import { Step2Metadata } from './Step2Metadata';
import { Step3Track } from './Step3Track';
import { Step4Details } from './Step4Details';
import { Step5Review } from './Step5Review';

/**
 * The staff form for a release.
 *
 * Flat, not a wizard — the customer's 5-step funnel is a path through one
 * submission, not the surface staff return to. Every field is shown at once and
 * nothing gates the Save button: the customer gates (validateDraft /
 * validateSubmit) are surfaced as warnings, never as blockers, because staff may
 * legitimately hold a record at a status that a submit-only rule would reject.
 *
 * One Save, no Draft. The customer wizard's Save Draft parks the record as
 * 'draft'; here the status comes from AdminAssignmentFields and the save
 * respects it, so a finished release is never demoted. A new record redirects
 * to its own edit URL once the server hands back an id — the same handshake the
 * publishing admin form uses.
 */
export const AdminReleaseForm: React.FC<{ recordId?: number | null }> = ({ recordId = null }) => {
  const [ownerProfileId, setOwnerProfileId] = useState<number | null>(null);

  const { bootstrap, form } = useFormBootstrap<ReleaseFormResponse>(
    'release', recordId, undefined, 'admin', ownerProfileId,
  );
  const {
    formData, updateFormData, updateTrack, changeProfile, handleTypeChange,
    adoptSavedRelease, dirty, setDirty,
  } = useReleaseForm(form, { scope: 'admin' });
  const { releaseId, saving, submitting, save } = useReleaseDraft(recordId, 'admin');
  // For a new record there is no persisted release yet, so the delete entry is
  // hidden until after the first save hands back an id.
  const persistedId = releaseId ?? recordId;
  const errors = useFieldErrors();
  const isNavigatingRef = useRef(false);
  const uploading = useUploadsInFlight();

  // Keep the bootstrap's owner in step with the form's.
  useEffect(() => {
    if (formData.profileid !== ownerProfileId) setOwnerProfileId(formData.profileid);
  }, [formData.profileid, ownerProfileId]);

  const {
    open: deleteOpen, setOpen: setDeleteOpen, lines: deleteLines,
    busy: deleting, openDelete, confirmDelete,
  } = useRecordDelete({
    recordId: persistedId,
    enabled: true,
    fetchPreview: fetchReleaseDeletePreview,
    destroy: destroyRelease,
    toLines: releaseDeleteLines,
    redirectTo: '/admin/releases',
  });

  useUnsavedChanges(dirty || uploading, isNavigatingRef);

  const handleSave = useCallback(async () => {
    errors.clear();
    if (!(await confirmStaffSave(formData))) return;

    try {
      const result = await save(() => buildReleaseFormData(formData));

      // Merge persisted ids/urls back so the next save updates rather than
      // duplicates. A new record needs its own URL; an edit stays put, because
      // a flat form is a place staff return to, not a funnel they exit.
      adoptSavedRelease(result);
      if (!recordId) {
        isNavigatingRef.current = true;
        window.location.href = `/v2/admin/releases/${result.id}/edit`;
      }
    } catch (e) {
      errors.capture(e);
    }
  }, [save, adoptSavedRelease, errors, recordId, formData]);

  // Staff edits are unrestricted, so a draft save is never refused — but the
  // record may be heading toward a status where the customer's own rules are
  // judged against its owner. Surfacing these as warnings keeps the save free
  // while telling staff what submit will check later.
  const issues = validateDraft(formData).issues.map((issue) => issue.message);

  return (
    <BootstrapProvider value={bootstrap}>
      <div className="container-lg py-3 pb-5">
        <div className="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
          <div>
            <nav aria-label={t('breadcrumb')}>
              <ol className="breadcrumb mb-0 p-0">
                <li className="breadcrumb-item"><a href="/v2/admin/releases">{t('All Releases')}</a></li>
                <li className="breadcrumb-item active" aria-current="page">
                  {recordId && <a href={"/v2/admin/releases/" + recordId}>{t('View Release')}</a>}
                </li>
              </ol>
            </nav>
            <h1 className="h3 fw-bold m-0">
              {recordId ? t('Edit Release') : t('New Release')}
            </h1>
          </div>

          {!bootstrap.loading && !bootstrap.error && (
            <div className="d-flex align-items-center gap-2">
              {persistedId && (
                <button type="button" onClick={openDelete} disabled={deleting}
                  className="btn btn-outline-danger btn-sm">{t('Delete')}</button>
              )}
              <button type="button" onClick={handleSave} disabled={saving || submitting || uploading}
                className="btn btn-primary btn-sm d-flex align-items-center gap-2">
                {saving && <span className="spinner-border spinner-border-sm" role="status" aria-hidden="true" />}
                <span>{saving ? t('Saving…') : t('Save release')}</span>
              </button>
            </div>
          )}
        </div>

        <UploadBlockingModal />

        <DeleteConfirmModal
          open={deleteOpen}
          title={formData.title || t('this release')}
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

        {!bootstrap.loading && !bootstrap.error && (
          <>
            <div className="alert alert-secondary py-2 small">
              <strong className="d-block">{t('Administrative override')}</strong>
              {t('You can edit any field at any status, and the record is saved as the customer rather than as you.')}{' '}
              {t('Draft validation is informational here — it does not block saving.')}
            </div>

            {issues.length > 0 && (
              <div className="alert alert-warning py-2 small">
                <strong className="d-block">{t('Worth checking before you save')}</strong>
                <ul className="mb-0 ps-3">{issues.map((w) => <li key={w}>{w}</li>)}</ul>
              </div>
            )}

            <div className="d-flex flex-column gap-4 mb-4">
              <AdminAssignmentFields
                profileId={formData.profileid}
                onProfileChange={changeProfile}
                hasCustomerData={formData.tracks.length > 0}
                status={formData.status}
                statuses={RELEASE_STATUSES}
                onStatusChange={(status) => updateFormData({ status })}
                fieldError={errors.fieldError}
              />

              <section>
                <Step1Type formData={formData} handleTypeChange={handleTypeChange} />
              </section>

              <section>
                <Step2Metadata
                  formData={formData}
                  updateFormData={updateFormData}
                  updateTrack={updateTrack}
                  fieldError={errors.fieldError}
                  scopedErrors={errors.scopedErrors}
                  scope="admin"
                  profileId={ownerProfileId}
                />
              </section>

              {formData.type === 'album' && (
                <section>
                  <Step3Track
                    formData={formData}
                    updateFormData={updateFormData}
                    updateTrack={updateTrack}
                    fieldError={errors.fieldError}
                    scopedErrors={errors.scopedErrors}
                    scope="admin"
                    profileId={ownerProfileId}
                  />
                </section>
              )}

              <section>
                <Step4Details
                  formData={formData}
                  updateFormData={updateFormData}
                  fieldError={errors.fieldError}
                  scope="admin"
                />
              </section>

              <section>
                <Step5Review formData={formData} />
              </section>
            </div>
          </>
        )}
      </div>
    </BootstrapProvider>
  );
}