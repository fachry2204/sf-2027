import React from 'react';
import { FormGroup, Input, Select } from '../../../../shared/components/ui';
import { ArtistManager } from '../../../../shared/components/ArtistManager';
import { useBootstrap } from '../../../../shared/context/BootstrapContext';
import type { TrackMetadata } from '../../../types/publishing';
import { t } from '../../../../shared/lib/i18n';

export interface ManualEntrySourceProps {
  metadata: TrackMetadata;
  onUpdate: (patch: Partial<TrackMetadata>) => void;
  fieldError: (key: string) => string | undefined;
}

export const ManualEntrySource: React.FC<ManualEntrySourceProps> = ({
  metadata,
  onUpdate,
  fieldError,
}) => {
  const { genres, languages } = useBootstrap();

  return (
    <div className="d-flex flex-column gap-3">

      <div className="row g-3">

        <div className="col-12 col-md-6">
          <FormGroup label={t('Song Title')} required error={fieldError('title')}>
            <Input
              type="text"
              value={metadata.title}
              error={Boolean(fieldError('title'))}
              placeholder={t('e.g. Tak Pernah Dihargai')}
              onChange={(e) => onUpdate({ title: e.target.value })}
            />
          </FormGroup>
        </div>

        <div className="col-12 col-md-6">
          <FormGroup label={t('Is this track instrumental?')} error={fieldError('instrumental')}>
            <div className="form-check">
              <input
                className="form-check-input"
                type="checkbox"
                id="manual-instrumental"
                checked={metadata.instrumental}
                onChange={(e) => onUpdate({ instrumental: e.target.checked })}
              />
              <label className="form-check-label" htmlFor="manual-instrumental">
                {t('This track is instrumental only')}
              </label>
            </div>
          </FormGroup>
        </div>

        <div className="col-12">
          <ArtistManager
            title={t('Primary Artists')}
            artists={metadata.primaryartists}
            onChange={(primaryartists) => onUpdate({ primaryartists })}
          />
        </div>

        <div className="col-12 col-md-6">
          <FormGroup label={t('Genre')} required error={fieldError('genre')}>
            <Select
              value={metadata.genre ?? ''}
              error={Boolean(fieldError('genre'))}
              onChange={(e) => onUpdate({ genre: e.target.value ? Number(e.target.value) : null })}
            >
              <option value="">{t('Select genre')}</option>
              {genres.map((g) => (
                <option key={g.id} value={g.id}>{g.legacy ? t(':name (Legacy)', { name: g.name }) : g.name}</option>
              ))}
            </Select>
          </FormGroup>
        </div>

        <div className="col-12 col-md-6">
          <FormGroup label={t('Language')} required error={fieldError('language')}>
            <Select
              value={metadata.language}
              error={Boolean(fieldError('language'))}
              onChange={(e) => onUpdate({ language: e.target.value })}
            >
              <option value="">{t('Select language')}</option>
              {languages.map((l) => (
                <option key={l.code} value={l.code}>{l.name}</option>
              ))}
            </Select>
          </FormGroup>
        </div>

        <div className="col-12 col-md-6">
          <FormGroup label="ISRC" required error={fieldError('isrc')}>
            <Input
              type="text"
              value={metadata.isrc}
              error={Boolean(fieldError('isrc'))}
              placeholder={t('e.g. ID-SF1-25-00101')}
              onChange={(e) => onUpdate({ isrc: e.target.value })}
            />
          </FormGroup>
          {/* i18n: split around <a> */}
          <p className='small text-muted'>{t('You can use')} <a href="https://www.isrcfinder.com/" target="_blank" rel="noopener noreferrer">ISRC Finder</a> {t('to find the ISRC of your track.')}</p>
        </div>

        <div className="col-12 col-md-6">
          <FormGroup label={t('Duration')} required error={fieldError('duration_minute') || fieldError('duration_second')}>
            <div className="d-flex align-items-center gap-2">
              <Input type="number" min={0} max={99} value={metadata.duration_minute || ''} placeholder={t('min')} onChange={(e) => onUpdate({ duration_minute: Number(e.target.value) || 0 })} />
              <span className="fw-bold">:</span>
              <Input type="number" min={0} max={59} value={metadata.duration_second || ''} placeholder={t('sec')} onChange={(e) => onUpdate({ duration_second: Number(e.target.value) || 0 })} />
            </div>
          </FormGroup>
        </div>

        <div className="col-12">
          <FormGroup label={t('Spotify Song Link')} required error={fieldError('sample')}>
            <Input
              type="url"
              value={metadata.sample}
              error={Boolean(fieldError('sample'))}
              placeholder="https://open.spotify.com/track/..."
              onChange={(e) => onUpdate({ sample: e.target.value })}
            />
          </FormGroup>
          <p className='small text-muted'>{t('To get the link: open the song on Spotify, click the three dots (⋯), choose Share, then click Copy Song Link.')}</p>
        </div>
      </div>
    </div>
  );
};
