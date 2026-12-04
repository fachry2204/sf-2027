import React from 'react';
import { ChevronRight } from 'lucide-react';
import { sfIcon } from '../../shared/components/SfIcon';
import { ReleaseData, ReleaseType } from '../types/release';
import { t } from '../../shared/lib/i18n';

const SingleIcon = sfIcon('music');
const AlbumIcon = sfIcon('album');

export const Step1Type = ({ formData, handleTypeChange }: { formData: ReleaseData, handleTypeChange: (type: ReleaseType) => void }) => {
  return (
    <div className="d-flex flex-column gap-4 align-items-center">
      {/* Step Header */}
      <div className="sf-wz-own-head" style={{ maxWidth: '800px', width: 'stretch' }}>
        <h2 className="h4 fw-bold">{t('Select Release Type')}</h2>
        <p className="text-muted small m-0">
          {t('Select whether you are releasing a single track or a collection of tracks (Album/EP).')}
        </p>
      </div>

      <div className="row g-4 max-w-4xl" style={{ maxWidth: '800px', width: 'stretch' }}>

        <div className="col-md-6">
          <div
            onClick={() => handleTypeChange('single')}
            role="button"
            tabIndex={0}
            aria-pressed={formData.type === 'single'}
            onKeyDown={(e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); handleTypeChange('single'); } }}
            className={`card h-100 border-2 cursor-pointer shadow-sm ${formData.type === 'single' && 'border-primary bg-primary bg-opacity-10'}`}
          >
            <div className="card-body p-4">
              <div className="d-flex justify-content-between align-items-start mb-4">
                <div className={`rounded d-flex align-items-center justify-content-center shadow-sm ${formData.type === 'single' && 'bg-primary text-dark'}`} style={{ width: '48px', height: '48px' }}>
                  <SingleIcon size={44} />
                </div>
                <span className={`badge rounded-pill text-uppercase ${formData.type === 'single' && 'bg-primary text-dark'}`} style={{ fontSize: '10px' }}>
                  {t('Option 1')}
                </span>
              </div>
              <h5 className="fw-bold mb-2">{t('1. Single')}</h5>
              <p className="small text-muted mb-4" style={{ minHeight: '60px' }}>
                {t('Release a single track. Perfect for dropping a hit song or promoting an upcoming album.')}
              </p>
              <div className={`border-top pt-3 d-flex justify-content-between align-items-center small fw-bold ${formData.type === 'single' && 'text-primary-emphasis'}`}>
                {t('Select Single')} <ChevronRight size={16} />
              </div>
            </div>
          </div>
        </div>

        <div className="col-md-6">
          <div
            onClick={() => handleTypeChange('album')}
            role="button"
            tabIndex={0}
            aria-pressed={formData.type === 'album'}
            onKeyDown={(e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); handleTypeChange('album'); } }}
            className={`card h-100 border-2 cursor-pointer shadow-sm ${formData.type === 'album'
              ? 'border-primary bg-primary bg-opacity-10'
              : ''
              }`}
          >
            <div className="card-body p-4">
              <div className="d-flex justify-content-between align-items-start mb-4">
                <div className={`rounded d-flex align-items-center justify-content-center shadow-sm ${formData.type === 'album' && 'bg-primary text-dark'}`} style={{ width: '48px', height: '48px' }}>
                  <AlbumIcon size={44} />
                </div>
                <span className={`badge rounded-pill text-uppercase ${formData.type === 'album' && 'bg-primary text-dark'}`} style={{ fontSize: '10px' }}>
                  {t('Option 2')}
                </span>
              </div>
              <h5 className="fw-bold mb-2">{t('2. Album / EP')}</h5>
              <p className="small text-muted mb-4" style={{ minHeight: '60px' }}>
                {t('Release a collection of 2 or more tracks. Ideal for EPs, full-length albums, or compilations.')}
              </p>
              <div className={`border-top pt-3 d-flex justify-content-between align-items-center small fw-bold ${formData.type === 'album' && 'text-primary-emphasis'}`}>
                {t('Select Album/EP')} <ChevronRight size={16} />
              </div>
            </div>
          </div>
        </div>

      </div>
    </div>
  );
};
