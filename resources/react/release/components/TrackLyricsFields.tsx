import React from 'react';
import { FormGroup, Select } from '../../shared/components/ui';
import { assetLabel } from './AssetCards';
import { useBootstrap } from '../../shared/context/BootstrapContext';
import type { ExplicitRating, Track } from '../types/release';
import { t } from '../../shared/lib/i18n';

const EXPLICIT_OPTIONS: Array<{ value: ExplicitRating; label: string }> = [
  { value: 'non-explicit', label: t('Not explicit') },
  { value: 'explicit', label: t('Explicit') },
  { value: 'clean', label: t('Clean (edited)') },
];

export interface TrackLyricsFieldsProps {
  track: Track;
  onChange: (updates: Partial<Track>) => void;
  err: (field: string) => string | undefined;
}

/**
 * Lyrics, lyric language and explicit rating.
 *
 * All three are `required_if:instrumental,0` in TrackRequest, so they are hidden
 * together when the track is instrumental rather than shown as optional.
 */
export const TrackLyricsFields: React.FC<TrackLyricsFieldsProps> = ({ track, onChange, err }) => {
  const { languages } = useBootstrap();

  return (
    <>
      <div className="col-12 mb-3">
        <div className="form-check">
          <input
            className="form-check-input"
            type="checkbox"
            id={`instrumental-${track.id}`}
            checked={track.instrumental}
            onChange={(e) => onChange({ instrumental: e.target.checked })}
          />
          <label className="form-check-label small fw-bold" htmlFor={`instrumental-${track.id}`}>
            {t('This track is instrumental')}
          </label>
        </div>
      </div>

      {!track.instrumental && (
        <>
          <div className="col-12 col-md-6">
            <FormGroup label={assetLabel('publishing', t('Lyrics Language'))} required error={err('lyriclang')}>
              <Select value={track.lyriclang} onChange={(e) => onChange({ lyriclang: e.target.value })}>
                {languages.map((l) => (
                  <option key={l.code} value={l.code}>
                    {l.name}
                  </option>
                ))}
              </Select>
            </FormGroup>
          </div>

          <div className="col-12 col-md-6">
            <FormGroup label={assetLabel('explicit', t('Explicit Rating'))} required error={err('explicit')}>
              <Select
                value={track.explicit}
                onChange={(e) => onChange({ explicit: e.target.value as ExplicitRating })}
              >
                {EXPLICIT_OPTIONS.map((o) => (
                  <option key={o.value} value={o.value}>
                    {o.label}
                  </option>
                ))}
              </Select>
            </FormGroup>
          </div>

          <div className="col-12">
            <FormGroup label={assetLabel('pencil', t('Lyrics'))} required error={err('lyrics')}>
              <textarea
                className={`form-control ${err('lyrics') ? 'is-invalid' : ''}`}
                rows={6}
                value={track.lyrics}
                onChange={(e) => onChange({ lyrics: e.target.value })}
              />
            </FormGroup>
          </div>
        </>
      )}
    </>
  );
};
