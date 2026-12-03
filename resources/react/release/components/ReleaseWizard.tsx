import React, { useCallback, useEffect, useRef, useState } from 'react';
import { destroyRelease, fetchReleaseDeletePreview, type ReleaseFormResponse } from '../../shared/api/releaseApi';
import { DeleteConfirmModal } from '../../shared/components/DeleteConfirmModal';
import { useRecordDelete } from '../../shared/hooks/useRecordDelete';
import { releaseDeleteLines } from '../../shared/lib/deleteLines';
import { AdminAssignmentFields } from '../../shared/components/AdminAssignmentFields';
import { RELEASE_STATUSES } from '../../shared/types/common';
import { WizardStepper, type WizardStep } from '../../shared/components/WizardStepper';
import { BootstrapProvider } from '../../shared/context/BootstrapContext';
import { useFieldErrors } from '../../shared/hooks/useFieldErrors';
import { useFormBootstrap } from '../../shared/hooks/useFormBootstrap';
import { useReleaseDraft } from '../../shared/hooks/useReleaseDraft';
import { useUploadsInFlight } from '../../shared/hooks/useTrackUpload';
import { UploadBlockingModal } from '../../shared/components/UploadBlockingModal';
import { useUnsavedChanges } from '../../shared/hooks/useUnsavedChanges';
import { notify } from '../../shared/lib/toast';
import { t } from '../../shared/lib/i18n';
import type { Scope } from '../../shared/types/common';
import { buildReleaseFormData } from '../utils';
import { validateDraft, validateSubmit } from '../validation';
import { useReleaseForm } from '../useReleaseForm';
import { Step1Type } from './Step1Type';
import { Step2Metadata } from './Step2Metadata';
import { Step3Track } from './Step3Track';
import { Step4Details } from './Step4Details';
import { Step5Review } from './Step5Review';

const ALL_STEPS: WizardStep[] = [
  { n: 1, title: t('Type'), hint: t('Single or album') },
  { n: 2, title: t('Details'), hint: t('Metadata and artwork') },
  { n: 3, title: t('Tracks'), hint: t('Audio and credits') },
  { n: 4, title: t('Release|step'), hint: t('Scheduling') },
  { n: 5, title: t('Review'), hint: t('Check and submit') },
];

export const ReleaseWizard: React.FC<{ recordId?: number | null; apiScope?: Scope }> = ({
  recordId = null,
  apiScope = 'customer',
}) => {
  const [currentStep, setCurrentStep] = useState(1);
  // Kept as state, not derived, so the bootstrap refetches when the customer
  // changes: in admin scope the release and its track catalogue belong to the
  // chosen customer, so picking a different one must reload the form.
  const [ownerProfileId, setOwnerProfileId] = useState<number | null>(null);

  // The admin and customer mounts share this component, so every hardcoded
  // customer URL sent staff to the customer surface mid-edit.
  const isAdmin = apiScope === 'admin';
  const listUrl = isAdmin ? '/v2/admin/releases' : '/v2/releases';
  const listLabel = isAdmin ? t('All Releases') : t('My Releases');
  const showUrl = (id: number | string) => (isAdmin ? `/v2/admin/releases/${id}` : `/v2/releases/${id}`);
  const editUrl = (id: number | string) => (isAdmin ? `/v2/admin/releases/${id}/edit` : `/v2/releases/${id}/edit`);

  const { bootstrap, form } = useFormBootstrap<ReleaseFormResponse>(
    'release', recordId, undefined, apiScope, ownerProfileId,
  );
  const {
    formData, updateFormData, updateTrack, changeProfile, handleTypeChange,
    adoptSavedRelease, dirty, setDirty,
  } = useReleaseForm(form, { scope: apiScope });
  // The hook derives ownerProfileId from the form's profileid; the local state
  // copy drives the bootstrap refetch above, so use that by reference here.
  const formOwnerProfileId = apiScope === 'admin' ? formData.profileid : null;
  // Keep the bootstrap's owner in step with the form's.
  useEffect(() => {
    if (apiScope === 'admin' && formData.profileid !== ownerProfileId) setOwnerProfileId(formData.profileid);
  }, [apiScope, formData.profileid, ownerProfileId]);
  const { releaseId, saving, submitting, save, submit } = useReleaseDraft(recordId, apiScope);
  const errors = useFieldErrors();
  const isNavigatingRef = useRef(false);
  // Leaving the track step unmounts the upload component mid-upload, so the
  // wizard holds still until every chunk has landed and merged.
  const uploading = useUploadsInFlight();

  const {
    open: deleteOpen, setOpen: setDeleteOpen, lines: deleteLines,
    busy: deleting, openDelete, confirmDelete,
  } = useRecordDelete({
    recordId: releaseId,
    enabled: apiScope === 'admin',
    fetchPreview: fetchReleaseDeletePreview,
    destroy: destroyRelease,
    toLines: releaseDeleteLines,
    redirectTo: '/admin/releases',
  });
  const steps = ALL_STEPS.filter((s) => !(formData.type === 'single' && s.n === 3));

  useUnsavedChanges(dirty || uploading, isNavigatingRef);

  const goToStep = useCallback(
    (step: number) => {
      if (uploading) {
        notify('error', t('Wait for the track upload to finish before moving on.'));
        return;
      }
      if (formData.type === 'single' && step === 3) return;
      setCurrentStep(Math.min(5, Math.max(1, step)));
    },
    [formData.type, uploading],
  );

  const handleNext = useCallback(() => {
    if (currentStep === 1 && !formData.type) {
      notify('error', t('Choose a release type to continue.'));
      return;
    }
    // Albums list tracks on their own step; singles edit theirs inside step 2.
    goToStep(currentStep === 2 && formData.type === 'single' ? 4 : currentStep + 1);
  }, [currentStep, formData.type, goToStep]);

  const handleBack = useCallback(() => {
    goToStep(currentStep === 4 && formData.type === 'single' ? 2 : currentStep - 1);
  }, [currentStep, formData.type, goToStep]);

  const handleSaveDraft = useCallback(async () => {
    errors.clear();

    const check = validateDraft(formData);
    if (!check.valid) {
      notify('error', check.issues[0].message);
      return;
    }

    try {
      const result = await save(() => buildReleaseFormData(formData));
      // Adopt persisted track ids + split sheets so the next save updates rather
      // than duplicates, and the picker flips to "existing" with the sheet the
      // server created on this save. A successful save clears dirty.
      adoptSavedRelease(result);

      if (result.id && window.location.pathname.endsWith('/create')) {
        isNavigatingRef.current = true;
        window.location.href = editUrl(result.id);
      }
    } catch (e) {
      errors.capture(e);
    }
  }, [formData, save, errors, adoptSavedRelease]);

  const handleSubmit = useCallback(async () => {
    errors.clear();

    // Check locally first — the server validates at submit, and a round trip to
    // learn a title is missing is a worse experience than saying so immediately.
    const check = validateSubmit(formData);
    if (!check.valid) {
      notify('error', t(':count item(s) still need attention before submitting.', { count: check.issues.length }));
      return;
    }

    try {
      const id = await submit(() => buildReleaseFormData(formData));
      isNavigatingRef.current = true;
      setDirty(false);
      window.location.href = showUrl(id);
    } catch (e) {
      errors.capture(e);
    }
  }, [formData, submit, errors]);

  return (
    <BootstrapProvider value={bootstrap}>
      <div className="container-lg py-3 pb-5">
        <div className="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-3">
          <div>
            <nav aria-label="breadcrumb">
              <ol className="breadcrumb mb-0 p-0">
                <li className="breadcrumb-item">
                  <a href={listUrl}>{listLabel}</a>
                </li>
              </ol>
            </nav>
            <h1 className="h3 fw-bold m-0">{recordId ? t('Edit Release') : t('Create New Release')}</h1>
          </div>

          {!bootstrap.loading && !bootstrap.error && (
            <div className="d-flex align-items-center gap-2">
              {/* Staff only, and only for a record that exists. Hard delete with
                  no undo, so the confirmation is the whole safety net. */}
              {apiScope === 'admin' && releaseId && (
                <button
                  type="button"
                  onClick={openDelete}
                  disabled={deleting}
                  className="btn btn-outline-danger btn-sm"
                >
                  {t('Delete')}
                </button>
              )}

              <button
                type="button"
                onClick={handleSaveDraft}
                disabled={saving || submitting || uploading}
                className="btn btn-outline-primary btn-sm d-flex align-items-center gap-2"
              >
                {saving && <span className="spinner-border spinner-border-sm" role="status" aria-hidden="true" />}
                <span>{saving ? t('Saving…') : releaseId ? t('Save Draft') : t('Create Draft')}</span>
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
        {errors.message && <div className="alert alert-danger py-2 small">{errors.message}</div>}

        {!bootstrap.loading && !bootstrap.error && (
          <>
            {/* Who the record belongs to and what state it is in decide what every
                later step offers, so staff set them before touching the steps. */}
            <AdminAssignmentFields
              profileId={formData.profileid}
              onProfileChange={changeProfile}
              hasCustomerData={formData.tracks.length > 0}
              status={formData.status}
              statuses={RELEASE_STATUSES}
              onStatusChange={(status) => updateFormData({ status })}
              fieldError={errors.fieldError}
            />

            <WizardStepper steps={steps} currentStep={currentStep} onStepClick={goToStep} />

            <div className="d-flex align-items-center justify-content-between mb-3">
              <button
                type="button"
                onClick={handleBack}
                disabled={currentStep === 1 || uploading}
                className="btn btn-outline-secondary btn-sm"
                style={{ minWidth: "100px" }}
              >
                {t('Previous')}
              </button>

              {currentStep < 5 ? (
                <button
                  type="button"
                  onClick={handleNext}
                  disabled={uploading}
                  className="btn btn-primary fw-bold btn-sm"
                  style={{ minWidth: "100px" }}
                >
                  {t('Next')}
                </button>
              ) : (
                <button
                  type="button"
                  onClick={handleSubmit}
                  disabled={submitting || saving || uploading}
                  className="btn btn-success text-white fw-bold btn-sm d-flex align-items-center gap-2"
                  style={{ minWidth: "100px" }}
                >
                  {submitting && (
                    <span className="spinner-border spinner-border-sm" role="status" aria-hidden="true" />
                  )}
                  <span>
                    {submitting || (apiScope === 'admin' && saving)
                      ? (apiScope === 'admin' ? t('Saving…') : t('Submitting…'))
                      : (apiScope === 'admin' ? t('Save release') : t('Submit Release'))}
                  </span>
                </button>
              )}
            </div>

            <div className="d-flex flex-column gap-4 mb-4">
              {currentStep === 1 && <Step1Type formData={formData} handleTypeChange={handleTypeChange} />}
              {currentStep === 2 && <Step2Metadata formData={formData} updateFormData={updateFormData} updateTrack={updateTrack} fieldError={errors.fieldError} scopedErrors={errors.scopedErrors} scope={apiScope} profileId={formOwnerProfileId} />}
              {currentStep === 3 && formData.type === 'album' && (<Step3Track formData={formData} updateFormData={updateFormData} updateTrack={updateTrack} fieldError={errors.fieldError} scopedErrors={errors.scopedErrors} scope={apiScope} profileId={formOwnerProfileId} />)}
              {currentStep === 4 && <Step4Details formData={formData} updateFormData={updateFormData} fieldError={errors.fieldError} scope={bootstrap.scope} />}
              {currentStep === 5 && <Step5Review formData={formData} />}
            </div>
          </>
        )}

      </div>
    </BootstrapProvider>
  );
};
