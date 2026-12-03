import React from 'react';
import { AlertCircle, CheckCircle2, Info } from 'lucide-react';
import { FormGroup } from '../../../shared/components/ui';
import { useBootstrap } from '../../../shared/context/BootstrapContext';
import { isShareValid } from '../../../shared/components/SongwriterManager';
import type { SplitSheetSummary } from '../../../shared/types/common';
import type { PublishingFormData } from '../../types/publishing';
import { SplitSheetBreakdown } from '../../../shared/components/SplitSheetBreakdown';
import { t } from '../../../shared/lib/i18n';
import { PostTermClause } from './PostTermClause';

export interface Step3Props {
  formData: PublishingFormData;
  onUpdate: (patch: Partial<PublishingFormData>) => void;
  fieldError: (key: string) => string | undefined;
  /** Set when an established sheet supplied the split, so step 2 was skipped. */
  selectedSheet?: SplitSheetSummary | null;
  /** Roster problems the server would reject on submit (rosterIssues from the wizard). */
  issues: string[];
}

const Row = ({ label, value }: { label: string; value: React.ReactNode }) => (
  <div className="d-flex justify-content-between gap-3 py-2 border-bottom">
    <span className="text-muted small">{label}</span>
    <span className="fw-bold small text-end">{value || <span className="text-danger">{t('Not provided')}</span>}</span>
  </div>
);

/**
 * Step 3 — review and submit.
 *
 * Renders ONE track. The prototype mapped over an array of selected tracks and
 * fell back to `[0]` in several places; one request registers one track.
 */
export const Step3ReviewSubmit: React.FC<Step3Props> = ({
  formData,
  onUpdate,
  fieldError,
  selectedSheet = null,
  issues,
}) => {
  const { genres, languages, capabilities, songwriterRoles } = useBootstrap();
  const roleLabel = (role: string) => songwriterRoles.find((r) => r.id === role)?.name ?? role;

  const { metadata, songwriters } = formData;
  const genreName = genres.find((g) => g.id === metadata.genre)?.name;
  const languageName = languages.find((l) => l.code === metadata.language)?.name ?? metadata.language;
  const sharesValid = isShareValid(songwriters);

  // Mirrors StorePublishingRequest: a catalog track's details are not re-validated.
  // Manual entry is excluded even with a track_id (a saved manual draft has one).
  const usesExistingTrack =
    (formData.trackId != null || formData.publishingTrackId != null) &&
    (formData.dataSource === 'existing_release' || formData.dataSource === 'established_split');

  return (
    <div className="d-flex flex-column gap-4 align-items-center">
      {/* Step Header */}
      <div style={{ maxWidth: '800px', width: 'stretch' }}>
        <h2 className="h5 fw-bold mb-1">{t('Review & submit')}</h2>
        <p className="text-muted small mb-0">{t('Check the details before submitting for registration.')}</p>
      </div>

      <div className="row max-w-4xl" style={{ maxWidth: '800px', width: 'stretch' }}>
        <div className="card">
          <div className='card-body'>
            {usesExistingTrack && (
              // Rows stay rendered underneath: the overlay explains them, it does not hide them.
              <div
                className="position-absolute top-0 start-0 w-100 h-100 rounded d-flex align-items-center justify-content-center p-4"
                style={{ backgroundColor: 'rgba(255, 255, 255, 0.8)', zIndex: 1 }}
              >
                <div className="d-flex align-items-start gap-2 p-3 rounded border border-info bg-info bg-opacity-10 text-info-emphasis small shadow-sm">
                  <Info size={18} className="flex-shrink-0" />
                  <span>
                    <strong className="d-block">{t('Existing track')}</strong>
                    {t('This track comes from your catalog and was already validated when its release was submitted, so its details are not validated again.')}
                  </span>
                </div>
              </div>
            )}
            <h3 className="h6 fw-bold mb-3">{t('Track')}</h3>
            <Row label={t('Title')} value={metadata.title} />
            {metadata.other_title && <Row label={t('Alternative title')} value={metadata.other_title} />}
            <Row
              label={t('Performer')}
              value={
                metadata.performer ||
                metadata.primaryartists.map((a) => a.name).filter(Boolean).join(', ')
              }
            />
            <Row
              label={t('Duration')}
              value={
                metadata.duration_minute || metadata.duration_second
                  ? `${metadata.duration_minute}:${String(metadata.duration_second).padStart(2, '0')}`
                  : ''
              }
            />
            <Row label={t('Genre')} value={genreName} />
            <Row label={t('Language')} value={languageName} />
            <Row label="ISRC" value={metadata.isrc} />
            <Row label="ISWC" value={metadata.iswc || <span className="text-muted">{t('Not assigned')}</span>} />
          </div>
        </div>

        <div className="card">
          <div className='card-body'>
            <h3 className="h6 fw-bold mb-3">{t('Songwriters')}</h3>

            {/* Step 2 is skipped for an established sheet, so this is the only place
                the user sees the split they are agreeing to. */}
            {selectedSheet && (
              <div className="alert alert-success py-2 small mb-3">
                <strong className="d-block">
                  {selectedSheet.reference
                    ? t('Using established split sheet :reference', { reference: selectedSheet.reference })
                    : t('Using established split sheet')}
                </strong>
                {t('Already agreed and signed by its members — no new signing round is needed.')}
              </div>
            )}

            {/* The roster being submitted, in every scenario — not the sheet's own
                members, which can differ (Step 2 prepends the owner to a ready sheet). */}
            <SplitSheetBreakdown
              members={songwriters}
              reference={selectedSheet?.reference}
              roleLabel={roleLabel}
              emptyMessage={t('No songwriters added.')}
            />

            {!sharesValid && (
              <div className="d-flex align-items-center gap-2 text-danger small mt-3">
                <AlertCircle size={16} />
                <span>{t('Shares must total exactly 100% before you can submit.')}</span>
              </div>
            )}

            {issues.length > 0 && (
              <ul className="text-danger small mb-0 mt-2 ps-3">
                {issues.map((issue) => <li key={issue}>{issue}</li>)}
              </ul>
            )}
          </div>
        </div>

        {/*
          Contract term is fixed at five years by PublishingService, so it is stated
          rather than offered as a choice. Making it selectable means exposing
          contract_expired_at / contract_auto_renew, which is backend work (B5).
        */}
        <div className="card">
          <div className='card-body'>
              <h3 className="h6 fw-bold mb-3">{t('Agreement')}</h3>

              <Row label={t('Term')} value={t('5 years from approval')} />

              {capabilities.canEditNote && (
                <div className="mt-3">
                  <FormGroup label={t('Internal note')} error={fieldError('note')}>
                    <textarea
                      className="form-control"
                      rows={3}
                      value={formData.note}
                      onChange={(e) => onUpdate({ note: e.target.value })}
                    />
                  </FormGroup>
                </div>
              )}

              <div className="form-check mt-3">
                <input
                  className={`form-check-input ${fieldError('accept_terms') ? 'is-invalid' : ''}`}
                  type="checkbox"
                  id="accept_terms"
                  checked={formData.acceptTerms}
                  onChange={(e) => onUpdate({ acceptTerms: e.target.checked })}
                />
                <label className="form-check-label small" htmlFor="accept_terms">
                  <PostTermClause />
                  . <span className="text-danger">*</span>
                </label>
                {fieldError('accept_terms') && (
                  <div className="invalid-feedback d-block">{fieldError('accept_terms')}</div>
                )}
              </div>
            </div>
        </div>

        {formData.acceptTerms && sharesValid && (
          <div className="d-flex align-items-center gap-2 text-success small">
            <CheckCircle2 size={16} />
            <span>{t('Ready to submit.')}</span>
          </div>
        )}
      </div>
    </div>
  );
};
