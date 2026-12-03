import React from 'react';
import { ChevronDown, ChevronUp, Plus, X } from 'lucide-react';
import type { Artist } from '../types/artist';
import { createEmptyArtist } from '../types/artist';
import { Input } from './ui';
import { t } from '../lib/i18n';
import { isValidUrl } from '../lib/url';

function moveItem<T>(list: T[], index: number, dir: -1 | 1): T[] {
  const target = index + dir;
  if (target < 0 || target >= list.length) return list;
  const next = [...list];
  [next[index], next[target]] = [next[target], next[index]];
  return next;
}

export const ArtistManager = ({
  artists,
  onChange,
  title,
}: {
  artists: Artist[];
  onChange: (artists: Artist[]) => void;
  title: string;
}) => {
  const update = (id: string, field: keyof Artist, value: string) =>
    onChange(artists.map((a) => (a.id === id ? { ...a, [field]: value } : a)));

  // Only flag what was typed; an empty field is a "required" problem, reported elsewhere.
  const urlError = (value: string | null | undefined) => ((value ?? '').trim() && !isValidUrl(value ?? '') ? t('Enter a valid URL starting with https://') : undefined);

  return (
    <div className="bg-light border rounded p-4 shadow-sm mb-4">
      <div className="d-flex align-items-center justify-content-between mb-3">
        <h4 className="h6 fw-bold mb-0">{title}</h4>
        <button
          type="button"
          onClick={() => onChange([...artists, createEmptyArtist()])}
          className="btn btn-primary btn-sm d-flex align-items-center gap-1 rounded-pill fw-bold"
          style={{ fontSize: '12px' }}
        >
          <Plus size={14} /> {t('Add')}
        </button>
      </div>

      {artists.length === 0 ? (
        <p className="small text-muted fst-italic mb-0">{t('No :title added yet.', { title: title.toLowerCase() })}</p>
      ) : (
        <div className="d-flex flex-column gap-3">
          {artists.map((artist, index) => (
            <div key={index} className="position-relative bg-primary-subtle border rounded p-3 shadow-sm">
              <div className="position-absolute top-0 end-0 mt-2 me-2 d-flex align-items-center gap-1">
                <button type="button" onClick={() => onChange(moveItem(artists, index, -1))} disabled={index === 0} className="btn btn-link text-secondary p-0" aria-label={t('Move up')}>
                  <ChevronUp size={16} />
                </button>
                <button type="button" onClick={() => onChange(moveItem(artists, index, 1))} disabled={index === artists.length - 1} className="btn btn-link text-secondary p-0" aria-label={t('Move down')}>
                  <ChevronDown size={16} />
                </button>
                <button type="button" onClick={() => onChange(artists.filter((a) => a.id !== artist.id))} className="btn btn-link text-secondary p-0" aria-label={t('Remove')}>
                  <X size={16} />
                </button>
              </div>

              <div className="row g-3 pe-4">
                <div className="col-12">
                  <label className="form-label text-muted fw-bold text-uppercase" style={{ fontSize: '10px' }}>
                    {t('Artist Name')} <span className="text-danger">*</span>
                  </label>
                  <Input value={artist.name} onChange={(e) => update(artist.id, 'name', e.target.value)} placeholder={t('e.g. John Doe')} className="form-control-sm" />
                </div>
                <div className="col-12 col-md-6">
                  <label className="form-label text-muted fw-bold text-uppercase" style={{ fontSize: '10px' }}>
                    {t('Instagram Profile URL')} <span className="text-danger">*</span>
                  </label>
                  <Input type="url" value={artist.social} onChange={(e) => update(artist.id, 'social', e.target.value)} placeholder="https://instagram.com/..." error={Boolean(urlError(artist.social))} className="form-control-sm" />
                  {urlError(artist.social) && <div className="invalid-feedback d-block">{urlError(artist.social)}</div>}
                </div>
                <div className="col-12 col-md-6">
                  <label className="form-label text-muted fw-bold text-uppercase" style={{ fontSize: '10px' }}>
                    {t('Spotify Profile URL')}
                  </label>
                  <Input type="url" value={artist.spotify} onChange={(e) => update(artist.id, 'spotify', e.target.value)} placeholder="https://open.spotify.com/..." error={Boolean(urlError(artist.spotify))} className="form-control-sm" />
                  {urlError(artist.spotify) && <div className="invalid-feedback d-block">{urlError(artist.spotify)}</div>}
                </div>
              </div>
            </div>
          ))}
        </div>
      )}
    </div>
  );
};
