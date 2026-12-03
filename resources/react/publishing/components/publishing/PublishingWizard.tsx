import React, { useCallback, useRef, useState } from 'react';
import type { PublishingFormResponse } from '../../../shared/api/publishingApi';
import { WizardStepper, type WizardStep } from '../../../shared/components/WizardStepper';
import { BootstrapProvider } from '../../../shared/context/BootstrapContext';
import { useFieldErrors } from '../../../shared/hooks/useFieldErrors';
import { useFormBootstrap } from '../../../shared/hooks/useFormBootstrap';
import { usePublishingDraft } from '../../../shared/hooks/usePublishingDraft';
import { useUnsavedChanges } from '../../../shared/hooks/useUnsavedChanges';
import type { TrackMetadata } from '../../types/publishing';
import { usePublishingForm } from '../../usePublishingForm';
import { Step1DataSource } from './Step1DataSource';
import { Step2SplitSelection } from './Step2SplitSelection';
import { Step3ReviewSubmit } from './Step3ReviewSubmit';
import { t } from '../../../shared/lib/i18n';

const buildSteps = (step2Skipped: boolean): WizardStep[] => [
  { n: 1, title: t('Track source'), hint: t('Split sheet, catalog or manual') },
  {
    n: 2,
    title: t('Split sheet & terms'),
    hint: step2Skipped ? t('Auto-configured from the sheet') : t('Writers and licensing'),
    skipped: step2Skipped,
  },
  { n: 3, title: t('Review & submit'), hint: t('Finalise registration') },
];

/**
 * The customer's three-step wizard.
 *
 * Customer-only since staff moved to AdminPublishingForm: the gates below are
 * written for someone creating their own request, and reimposing them on staff
 * (who the server lets change anything) made a correction impossible to save.
 */
export const PublishingWizard: React.FC<{ recordId?: number | null }> = ({
  recordId = null,
}) => {
  const [currentStep, setCurrentStep] = useState(1);

  const { bootstrap, form } = useFormBootstrap<PublishingFormResponse>(
    'publishing', recordId, undefined, 'customer', null,
  );
  const { saving, submitting, saveDraft, submit } = usePublishingDraft(recordId, 'customer');
  const errors = useFieldErrors();
  const isNavigatingRef = useRef(false);

  const {
    formData,
    patch,
    dirty,
    setDirty,
    splitSheets,
    splitSheetsLoading,
    catalogTracks,
    selectedSheet,
    isStep2Skipped,
    isStep1Complete,
    availabilityIssue,
    submitIssues,
    selectRecording,
    changeDataSource,
    selectSplitSheet,
    buildPayload,
  } = usePublishingForm(form, bootstrap.currentUser);

  useUnsavedChanges(dirty, isNavigatingRef);

  const steps = buildSteps(isStep2Skipped);

  // Step 2 has nothing to ask when the split is already established, so it is
  // stepped over in both directions rather than shown empty.
  const goNext = () => setCurrentStep(currentStep === 1 && isStep2Skipped ? 3 : Math.min(3, currentStep + 1));
  const goPrev = () => setCurrentStep(currentStep === 3 && isStep2Skipped ? 1 : Math.max(1, currentStep - 1));

  const handleSaveDraft = useCallback(async () => {
    errors.clear();
    try {
      const result = await saveDraft(buildPayload);
      setDirty(false);
      // First save on the create page: move to the edit page for this draft,
      // the way the release wizard does.
      if (!recordId && window.location.pathname.endsWith('/create')) {
        isNavigatingRef.current = true;
        window.location.href = `/v2/publishing/${result.id}/edit`;
      }
    } catch (e) {
      errors.capture(e);
    }
  }, [saveDraft, buildPayload, errors, setDirty, recordId]);

  const handleSubmit = useCallback(async () => {
    errors.clear();
    try {
      const result = await submit(buildPayload);
      isNavigatingRef.current = true;
      setDirty(false);
      window.location.href = `/v2/publishing/${result.id}`;
    } catch (e) {
      errors.capture(e);
      // Field errors live on step 1 or 2; send the user back rather than leaving
      // them on a review screen with no visible cause.
      setCurrentStep(1);
    }
  }, [submit, buildPayload, errors, setDirty]);

  return (
    <BootstrapProvider value={bootstrap}>
      <div className="container-lg py-3 pb-5">
        <div className="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-3">
          <div>
            <nav aria-label={t('breadcrumb')}>
              <ol className="breadcrumb mb-0 p-0">
                <li className="breadcrumb-item"> <a href="/v2/publishing">{t('My Publishing Requests')}</a></li>
                <li className="breadcrumb-item active" aria-current="page">
                  {recordId ? (
                    <a href={"/v2/publishing/" + recordId}>{t('View Publishing Request')}</a>
                  ) : t('New')}
                </li>
              </ol>
            </nav>
            <h1 className="h3 fw-bold m-0">
              {recordId ? t('Edit Publishing Request') : t('New Song Publishing Registration')}
             </h1>
          </div>

          {!bootstrap.loading && !bootstrap.error && (
            <div className="d-flex align-items-center gap-2">
              <button
                type="button"
                onClick={handleSaveDraft}
                disabled={saving || submitting}
                className="btn btn-outline-primary btn-sm d-flex align-items-center gap-2"
              >
                {saving && <span className="spinner-border spinner-border-sm" role="status" aria-hidden="true" />}
                <span>{saving ? t('Saving…') : t('Save Draft')}</span>
              </button>
            </div>
          )}
        </div>

        {bootstrap.loading && (
          <div className="d-flex align-items-center gap-2 text-muted py-3">
            <span className="spinner-border spinner-border-sm" role="status" aria-hidden="true" />
            <span className="small">{t('Loading form…')}</span>
          </div>
        )}

        {bootstrap.error && <div className="alert alert-warning py-2 small">{bootstrap.error}</div>}
        {errors.message && <div className="alert alert-danger py-2 small">{errors.message}</div>}
        {availabilityIssue && <div className="alert alert-warning py-2 small">{availabilityIssue}</div>}
          
        {!bootstrap.loading && !bootstrap.error && (
          <>
            <WizardStepper
              steps={steps}
              currentStep={currentStep}
              onStepClick={(step) => {
                // Same gate as the Next button: the stepper must not skip Step 1's prerequisites.
                if (step > 1 && !isStep1Complete) return;
                setCurrentStep(step === 2 && isStep2Skipped ? 1 : step);
              }}
            />

            <div className="d-flex align-items-center justify-content-between mb-3">
              <button
                type="button"
                onClick={goPrev}
                disabled={currentStep === 1}
                className="btn btn-outline-secondary btn-sm"
                style={{ minWidth: "100px" }}
              >
                {t('Previous')}
              </button>

              {currentStep < 3 ? (
                <button
                  type="button"
                  onClick={goNext}
                  disabled={currentStep === 1 && !isStep1Complete}
                  className="btn btn-primary fw-bold btn-sm"
                  style={{ minWidth: "100px" }}
                >
                  {t('Next')}
                </button>
              ) : (
                <button
                  type="button"
                  onClick={handleSubmit}
                  disabled={!formData.acceptTerms || submitting || saving || availabilityIssue !== null || submitIssues.length > 0}
                  className="btn btn-success text-white fw-bold btn-sm d-flex align-items-center gap-2"
                  style={{ minWidth: "100px" }}
                >
                  {submitting && (
                    <span className="spinner-border spinner-border-sm" role="status" aria-hidden="true" />
                  )}
                  <span>
                    {submitting
                      ? t('Submitting…')
                      : t('Submit Registration')}
                  </span>
                </button>
              )}
            </div>

            <div className="d-flex flex-column gap-4 mb-4">
              {currentStep === 1 && ( <Step1DataSource formData={formData} catalogTracks={catalogTracks} splitSheets={splitSheets} splitSheetsLoading={splitSheetsLoading} onChangeDataSource={changeDataSource} onSelectRecording={selectRecording} onSelectSplitSheet={selectSplitSheet} onUpdateMetadata={(p: Partial<TrackMetadata>) => patch({ metadata: { ...formData.metadata, ...p } }) } fieldError={errors.fieldError} /> )}
              {currentStep === 2 && !isStep2Skipped && ( <Step2SplitSelection formData={formData} splitSheets={splitSheets} splitSheetsLoading={splitSheetsLoading} onSelectSplitSheet={selectSplitSheet} onChangeSongwriters={(songwriters) => patch({ songwriters })} scopedErrors={errors.scopedErrors} fieldError={errors.fieldError} /> )}
              {currentStep === 3 && ( <Step3ReviewSubmit formData={formData} onUpdate={patch} fieldError={errors.fieldError} selectedSheet={isStep2Skipped ? selectedSheet : null} issues={submitIssues} /> )}
            </div>
          </>
        )}
      </div>
    </BootstrapProvider>
  );
};
