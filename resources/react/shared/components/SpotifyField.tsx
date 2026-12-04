import React, { useState } from 'react';
import { apiGet } from '../api/client';
import { t } from '../lib/i18n';
import { notify } from '../lib/toast';
import { sfIcon } from './SfIcon';
import { Input } from './ui';

interface Checked {
  id: string;
  /** Null when no API keys are set: only the link's form was checked. */
  name: string | null;
  url: string;
}

const Success = sfIcon('success');

export const SpotifyField = ({ value, onChange, error }: { value: string; onChange: (value: string) => void; error?: boolean }) => {
  const [checking, setChecking] = useState(false);
  const [checked, setChecked] = useState<Checked | null>(null);

  const check = async () => {
    setChecking(true);
    try {
      const { data } = await apiGet<{ data: Checked }>(`/common/spotify-artist?url=${encodeURIComponent(value.trim())}`);
      setChecked(data);
      onChange(data.url);
    } catch (e) {
      setChecked(null);
      notify('error', e instanceof Error ? e.message : t('Spotify could not be reached. Try again later.'), {
        title: t('Spotify check failed'),
        hint: t('Open the artist page on Spotify, choose Share, copy the artist link and paste it here.'),
      });
    } finally {
      setChecking(false);
    }
  };

  return (
    <>
      <div className="d-flex gap-2 align-items-center">
        <div className="sf-in flex-grow-1">
          <i className="bx bxl-spotify" aria-hidden="true" />
          <Input type="url" value={value} onChange={(e) => onChange(e.target.value)} placeholder="https://open.spotify.com/artist/..." error={error} className="form-control-sm" />
        </div>
        <button type="button" className="btn btn-outline-secondary btn-sm flex-shrink-0 fw-bold" onClick={check} disabled={checking || !value.trim()}>
          {checking ? t('Checking...') : t('Check')}
        </button>
      </div>
      {/* Shown only while the field still holds the link that was checked. */}
      {checked && checked.url === value && (
        <div className="small mt-1 d-flex gap-1 align-items-start" role="status">
          <Success size={16} />
          <span>
            {checked.name ? <>{t('Artist on Spotify:')} <strong>{checked.name}</strong></> : t('Link format is valid. The artist was not verified: the Spotify API is not set up yet.')}
            <br />
            <span className="text-muted">Spotify ID: {checked.id}</span>
          </span>
        </div>
      )}
    </>
  );
};
