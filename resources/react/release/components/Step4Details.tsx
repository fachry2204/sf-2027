import React from 'react';
import { Calendar } from 'lucide-react';
import { FormGroup } from '../../shared/components/ui';
import type { ReleaseData } from '../types/release';
import { getMinReleaseDate, getPreReleaseMaxDate, getPreReleaseMinDate } from '../utils';
import { t } from '../../shared/lib/i18n';

export const Step4Details = ({
  formData,
  updateFormData,
  fieldError,
  scope,
}: {
  formData: ReleaseData;
  updateFormData: (data: Partial<ReleaseData>) => void;
  fieldError: (key: string) => string | undefined;
  scope: 'customer' | 'admin';
}) => (
  <div className="d-flex flex-column gap-4 align-items-center">

    <div className="sf-wz-own-head" style={{ maxWidth: '800px', width: 'stretch' }}>
      <h2 className="h4 fw-bold">{t('Release Scheduling')}</h2>
      <p className="text-muted small m-0">{t('Configure when and how your music will be distributed.')}</p>
    </div>

    <div className="card" style={{ maxWidth: '800px', width: 'stretch' }}>
      <div className="card-body">
        <div className='row g-3'>
          <div className='col-12'>
            <div className='mb-3'>
              <label className="form-label small fw-bold text-uppercase text-secondary mb-2">
                {t('Previous Release Status')}
              </label>

              <div className="mb-3">
                <label className="d-flex align-items-start gap-3" style={{ cursor: 'pointer' }}>
                  <div className="pt-1">
                    <input
                      type="checkbox"
                      checked={formData.released}
                      onChange={(e) => updateFormData({ released: e.target.checked })}
                      className="form-check-input mt-0"
                    />
                  </div>
                  <div>
                    <span className="fw-bold d-block mb-1">{t('This release was previously distributed')}</span>
                    <span className="small text-muted d-block">
                      {t('Check this if the album or single has already been released outside Soundfresh, for example through another distributor or label.')}
                    </span>
                  </div>
                </label>
              </div>
            </div>
          </div>

          {formData.released && (
            <>
              <div className='col-12'>
                <div className='mb-3'>
                  <FormGroup
                    label={t('Original Release Date')}
                    required
                    error={fieldError('releaseddate')}
                    helpText={t('The date this release was originally distributed.')}
                  >
                    <div className="input-group shadow-sm">
                      <span className="input-group-text bg-light">
                        <Calendar size={18} className="text-muted" />
                      </span>
                      {/*
                      Distinct from releaseon. The prototype bound both date
                      inputs to the same field, so setting the original release
                      date silently overwrote the planned one.
                    */}
                      <input
                        type="date"
                        value={formData.releaseddate}
                        onChange={(e) => updateFormData({ releaseddate: e.target.value })}
                        className="form-control"
                      />
                    </div>
                  </FormGroup>
                </div>
              </div>

              <div className='col-12'>
                <div className='mb-3'>
                  <FormGroup
                    label={t('Original UPC / EAN')}
                    error={fieldError('upc')}
                    helpText={t('The 12 or 13 digit barcode from the original release.')}
                  >
                    <input
                      type="text"
                      value={formData.upc}
                      onChange={(e) => updateFormData({ upc: e.target.value })}
                      className="form-control shadow-sm"
                      placeholder={t('e.g. 195081234567')}
                    />
                  </FormGroup>
                </div>
              </div>
            </>
          )}

          <div className='col-12'>
            <div className='mb-3'>
              <FormGroup
                label={t('Planned Release Date')}
                required
                error={fieldError('releaseon')}
                helpText={scope === 'admin'
                  ? t('Set the planned distribution date.')
                  : t('Must be at least 14 days from today to allow for store ingestion and playlist pitching.')}
              >
                <div className="input-group shadow-sm">
                  <span className="input-group-text bg-light">
                    <Calendar size={18} className="text-muted" />
                  </span>
                  <input
                    type="date"
                    min={scope === 'admin' ? undefined : getMinReleaseDate()}
                    value={formData.releaseon}
                    onChange={(e) => {
                      const releaseon = e.target.value;
                      const updates: Partial<ReleaseData> = { releaseon };

                      if (releaseon && formData.tiktok_ytmusic_rerelease_date) {
                        const min = getPreReleaseMinDate(releaseon);
                        const max = getPreReleaseMaxDate(releaseon);
                        const current = formData.tiktok_ytmusic_rerelease_date;

                        if (current < min) {
                          updates.tiktok_ytmusic_rerelease_date = min;
                        } else if (current > max) {
                          updates.tiktok_ytmusic_rerelease_date = max;
                        }
                      }

                      updateFormData(updates);
                    }}
                    className="form-control"
                  />
                </div>
              </FormGroup>
            </div>
          </div>

          <div className='col-12'>
            <div className='mb-3'>
              <FormGroup
                label={t('TikTok & YouTube Music Pre-Release Date (prior to planned release date)')}
                error={fieldError('tiktok_ytmusic_rerelease_date')}
                helpText={t('Allows creators to use your audio before the official release date. Defaults to 7 days prior.')}
              >
                <div className="input-group shadow-sm">
                  <span className="input-group-text bg-light">
                    <Calendar size={18} className="text-muted" />
                  </span>
                  <input
                    type="date"
                    min={getPreReleaseMinDate(formData.releaseon)}
                    max={getPreReleaseMaxDate(formData.releaseon)}
                    value={formData.tiktok_ytmusic_rerelease_date}
                    onChange={(e) => updateFormData({ tiktok_ytmusic_rerelease_date: e.target.value })}
                    className="form-control"
                  />
                </div>
              </FormGroup>
            </div>
          </div>
        </div>

      </div>
    </div>
  </div>
);
