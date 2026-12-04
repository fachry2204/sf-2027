import React, { useEffect, useState } from 'react';
import { sfIcon } from '../../shared/components/SfIcon';
import { fetchSubgenres, fetchVersions } from '../../shared/api/commonApi';
import { FileDropzone, FormGroup, Input, Select } from '../../shared/components/ui';
import { useBootstrap } from '../../shared/context/BootstrapContext';
import { notify } from '../../shared/lib/toast';
import { t } from '../../shared/lib/i18n';
import type { FileValue, Option, Scope, SubgenreOption } from '../../shared/types/common';
import { requiresIpl, Track, type ReleaseData } from '../types/release';
import { toFileValue, revokeFileUrl, snapshotFile, EMPTY_FILE_VALUE } from '../../shared/lib/fileValue';
import { ArtistManager } from '../../shared/components/ArtistManager';
import { TrackFormContent } from './TrackFormContent';
import { CoverCard, assetLabel } from './AssetCards';

async function readImageDimensions(file: File): Promise<{ width: number; height: number } | null> {
  return new Promise((resolve) => {
    const url = URL.createObjectURL(file);
    const img = new Image();
    img.onload = () => {
      URL.revokeObjectURL(url);
      resolve({ width: img.naturalWidth, height: img.naturalHeight });
    };
    img.onerror = () => {
      URL.revokeObjectURL(url);
      resolve(null);
    };
    img.src = url;
  });
}

/** Mirrors ReleaseService::coverErrors(): JPEG, exactly 3000x3000. */
async function validateCoverImage(file: File): Promise<string | null> {
  if (file.type !== 'image/jpeg') {
    return t('Cover art must be a .jpg or .jpeg file.');
  }

  const dimensions = await readImageDimensions(file);
  if (!dimensions) {
    return t('Cover art must be a valid image file.');
  }
  if (dimensions.width !== 3000 || dimensions.height !== 3000) {
    return t('Cover art must be exactly 3000x3000 pixels.');
  }

  return null;
}

export const Step2Metadata = ({
  formData,
  updateFormData,
  updateTrack,
  fieldError,
  scopedErrors,
  scope = 'customer',
  profileId = null,
  part,
}: {
  formData: ReleaseData;
  updateFormData: (data: Partial<ReleaseData>) => void;
  updateTrack: (index: number, updates: Partial<Track>) => void;
  fieldError: (key: string) => string | undefined;
  scopedErrors: (prefix: string) => Record<string, string[]>;
  /** Which route group the split-sheet listing hits: 'customer' or 'admin'. */
  scope?: Scope;
  /**
   * Admin scope only: the customer the release belongs to, so the sheets shown
   * are theirs and not the staff member's. Null in customer scope.
   */
  profileId?: number | null;
  /** Wizard only: 'assets' is cover and audio, 'details' everything else; omitted shows both. */
  part?: 'assets' | 'details';
}) => {
  const { genres, languages } = useBootstrap();
  const [versions, setVersions] = useState<Option[]>([]);
  const [subgenres, setSubgenres] = useState<SubgenreOption[]>([]);
  const [subgenreLoading, setSubgenreLoading] = useState(false);

  // ?current= keeps a retired version selectable on an existing release.
  useEffect(() => {
    fetchVersions(formData.version).then(setVersions).catch(() => setVersions([]));
  }, [formData.version]);

  // Subgenres are scoped to the chosen genre and load on demand, matching the
  // Blade's behaviour rather than shipping every subgenre up front.
  useEffect(() => {
    if (formData.genre == null) {
      setSubgenres([]);
      return;
    }
    setSubgenreLoading(true);
    fetchSubgenres(formData.genre, formData.subgenre).then(setSubgenres).catch(() => setSubgenres([])).finally(() => setSubgenreLoading(false));
  }, [formData.genre, formData.subgenre]);

  const needsIpl = requiresIpl(formData.version);
  const rich = part === 'assets';
  const ErrorIcon = sfIcon('error');
  const InfoIcon = sfIcon('info');

  const set = (updates: Partial<Track>) => updateTrack(0, updates);
  const err = (field: string) => fieldError(`tracks.0.${field}`);

  const handleCoverSelect = async (v: FileValue) => {
    if (!v.file) {
      revokeFileUrl(formData.cover.url);
      updateFormData({ cover: EMPTY_FILE_VALUE });
      return;
    }

    let file: File;
    try {
      file = await snapshotFile(v.file);
    } catch {
      notify('error', t('This file can no longer be read. Please select it again.'));
      return;
    }

    const error = await validateCoverImage(file);
    if (error) {
      notify('error', error, {
        title: t('Cover upload failed'),
        file: file.name,
        hint: t('Use a .jpg or .jpeg file of exactly 3000x3000 px, then upload it again.'),
      });
      return;
    }

    revokeFileUrl(formData.cover.url);
    updateFormData({ cover: toFileValue(file) });
  };

  const handleIplSelect = async (v: FileValue) => {
    let file: File | null = null;
    if (v.file) {
      try {
        file = await snapshotFile(v.file);
      } catch {
        notify('error', t('This file can no longer be read. Please select it again.'));
        return;
      }
    }
    revokeFileUrl(formData.ipl.url);
    updateFormData({ ipl: toFileValue(file) });
  };

  return (
    <div className="d-flex flex-column gap-4 align-items-center">
      <div className="sf-wz-own-head" style={{ maxWidth: '800px', width: 'stretch' }}>
        <h2 className="h4 fw-bold">{formData.type === 'single' ? t('Release & Track Information') : t('Release Metadata')}</h2>
        <p className="text-muted small m-0">
          {formData.type === 'single'
            ? t('Enter the overarching details and upload cover art for your single.')
            : t('Enter the overarching details and upload cover art for your album/EP.')}
        </p>
      </div>

      {part !== 'details' && (
      <div className='card mb-0' style={{ maxWidth: '800px', width: 'stretch' }}>
        <div className='card-body'>
          <div className='row'>
            <div className='col-12 col-md-6'>
              <FormGroup label={rich ? assetLabel('image', t('Cover Art')) : t('Cover Art')} required error={fieldError('cover')}>
                <FileDropzone
                  label={t('Upload Cover')}
                  accept=".jpg,.jpeg"
                  value={formData.cover}
                  onChange={handleCoverSelect}
                  renderFilled={rich ? ({ replace, remove }) => (
                    <CoverCard value={formData.cover} replace={replace} remove={remove} />
                  ) : undefined}
                />
              </FormGroup>

            </div>
            {rich ? (
            <div className='col-12 col-md-6 d-flex flex-column justify-content-center gap-2 small'>
              <div className="sf-wz-rule">
                <InfoIcon size={22} />
                <div><strong>{t('Cover requirements')}</strong><div>{t('Cover art must be a square .jpg or .jpeg file at 3000x3000 px, not blurry or pixelated.')}</div></div>
              </div>
              <div className="sf-wz-rule is-bad">
                <ErrorIcon size={22} />
                <div><strong>{t('It cannot contain:')}</strong>
                  <ul className="ps-3 mb-0">
                  <li>{t('Text that is not identical to the release data (artist, title, label).')}</li>
                  <li>{t('Brand logos, social media logos or handles.')}</li>
                  <li>{t('Contact information, store names, addresses or advertisements.')}</li>
                </ul>
                </div>
              </div>
            </div>
            ) : (
            <div className='col-12 col-md-6 d-flex flex-column justify-content-center'>
              <p className="small text-muted">
                {t('Cover art must be a square .jpg or .jpeg file at 3000x3000 px, not blurry or pixelated.')}
              </p>
              <div className="small text-muted">
                <strong>{t('It cannot contain:')}</strong>
                <ul className="ps-3 mb-0">
                  <li>{t('Text that is not identical to the release data (artist, title, label).')}</li>
                  <li>{t('Brand logos, social media logos or handles.')}</li>
                  <li>{t('Contact information, store names, addresses or advertisements.')}</li>
                </ul>
              </div>
            </div>
            )}
          </div>
        </div>
      </div>
      )}

      {!(part === 'assets' && formData.type === 'album') && (
      <div className='card mb-0' style={{ maxWidth: '800px', width: 'stretch' }}>
        <div className='card-body'>
          <div className="row g-3">

            {/* Primary artists (if album)*/}
            {formData.type === 'album' ? (
              <>
                <div className="col-12">
                  <FormGroup
                    label={assetLabel('document', t('Album Title'))}
                    required
                    error={fieldError('title')}
                  >
                    <Input
                      value={formData.title}
                      error={Boolean(fieldError('title'))}
                      onChange={(e) => updateFormData({ title: e.target.value })}
                      placeholder={t('e.g. Midnight Memories')}
                      autoFocus
                    />
                  </FormGroup>
                </div>

                <div className="col-12">
                  <FormGroup label={assetLabel('publishing', t('Title Language'))} error={fieldError('titlelang')} required>
                    <Select
                      value={formData.titlelang}
                      error={Boolean(fieldError('titlelang'))}
                      onChange={(e) => updateFormData({ titlelang: e.target.value })}
                    >
                      {languages.map((l) => (
                        <option key={l.code} value={l.code}>
                          {l.name}
                        </option>
                      ))}
                    </Select>
                  </FormGroup>
                </div>

                <div className="col-12">
                  <FormGroup label={assetLabel('play', t('Version'))} required error={fieldError('version')}>
                    <Select
                      value={formData.version ?? ''}
                      error={Boolean(fieldError('version'))}
                      onChange={(e) => {
                        const version = e.target.value ? Number(e.target.value) : null;
                        // The server deletes the IPL when the version reverts to
                        // original; mirror that so a stale licence is not left
                        // attached to a release that no longer needs one.
                        updateFormData(
                          requiresIpl(version)
                            ? { version }
                            : { version, ipl: EMPTY_FILE_VALUE },
                        );
                      }}
                    >
                      <option value="">{t('Select version')}</option>
                      {versions.map((v) => (
                        <option key={v.id} value={v.id}>
                          {v.legacy ? t(':name (Legacy)', { name: v.name }) : v.name}
                        </option>
                      ))}
                    </Select>
                  </FormGroup>

                  {/*
                        IPL — Izin Penggunaan Lagu. Required for any non-original version.
                        ReleaseService validates it by hand at submit because it is a file
                        rather than a payload field.
                      */}
                  {needsIpl && (
                    <div className="d-flex align-items-center justify-content-center">
                      <FormGroup
                        label={assetLabel('document', t('Music Usage License (IPL)'))}
                        required
                        error={fieldError('ipl')}
                        helpText={t('Required because this release is not an original version.')}
                      >
                        <FileDropzone
                          label={t('Upload IPL')}
                          accept=".pdf,.jpg,.jpeg,.png"
                          icon={sfIcon('document')}
                          value={formData.ipl}
                          onChange={handleIplSelect}
                        />
                      </FormGroup>
                    </div>
                  )}
                </div>

                <div className="col-12">
                  <FormGroup label={assetLabel('layers', t('Record Label'))} error={fieldError('recordlabel')} required>
                    <Input
                      value={formData.recordlabel}
                      error={Boolean(fieldError('recordlabel'))}
                      onChange={(e) => updateFormData({ recordlabel: e.target.value })}
                      placeholder={t('Independent or label name')}
                    />
                  </FormGroup>
                </div>

                <div className="col-12 col-lg-6">
                  <FormGroup label={assetLabel('music', t('Primary Genre'))} required error={fieldError('genre')}>
                    <Select
                      value={formData.genre ?? ''}
                      error={Boolean(fieldError('genre'))}
                      onChange={(e) =>
                        updateFormData({
                          genre: e.target.value ? Number(e.target.value) : null,
                          // Subgenres belong to a genre; keeping the old one would
                          // submit a mismatched pair.
                          subgenre: null,
                        })
                      }
                    >
                      <option value="">{t('Select genre')}</option>
                      {genres.map((g) => (
                        <option key={g.id} value={g.id}>
                          {g.legacy ? t(':name (Legacy)', { name: g.name }) : g.name}
                        </option>
                      ))}
                    </Select>
                  </FormGroup>
                </div>

                <div className="col-12 col-lg-6">
                  <FormGroup label={assetLabel('layers', t('Subgenre'))} required error={fieldError('subgenre')}>
                    <Select
                      value={formData.subgenre ?? ''}
                      error={Boolean(fieldError('subgenre'))}
                      disabled={formData.genre == null || subgenreLoading}
                      onChange={(e) =>
                        updateFormData({ subgenre: e.target.value ? Number(e.target.value) : null })
                      }
                    >
                      <option value="">
                        {formData.genre == null ? t('Choose a genre first') : subgenreLoading ? t('Loading...') : t('Select subgenre')}
                      </option>
                      {subgenres.map((s) => (
                        <option key={s.id} value={s.id}>
                          {s.legacy ? t(':name (Legacy)', { name: s.name }) : s.name}
                        </option>
                      ))}
                    </Select>
                  </FormGroup>
                </div>
                <div className='col-12'>
                  <FormGroup label={t('Primary Artists')} required error={fieldError('primaryartists')}>
                    <ArtistManager
                      title={t('Primary Artists')}
                      artists={formData.primaryartists}
                      onChange={(primaryartists) => updateFormData({ primaryartists })}
                    />
                  </FormGroup>
                </div>
              </>
            ) : (
              <>
                <div className='col-12'>
                  <TrackFormContent
                    type={formData.type}
                    part={part}
                    track={formData.tracks[0]}
                    index={0}
                    set={set}
                    err={err}
                    scopedErrors={scopedErrors}
                    scope={scope}
                    profileId={profileId}
                    // ReleaseService validates the IPL by hand at submit because it is a file
                    // rather than a payload field. Required for any non-original version.
                    singleFields={{
                      version: (
                          <FormGroup label={assetLabel('play', t('Version'))} required error={fieldError('version')}>
                            <Select
                              value={formData.version ?? ''}
                              error={Boolean(fieldError('version'))}
                              onChange={(e) => {
                                const version = e.target.value ? Number(e.target.value) : null;
                                // The server deletes the IPL when the version reverts to
                                // original; mirror that so a stale licence is not left
                                // attached to a release that no longer needs one.
                                updateFormData(
                                  requiresIpl(version)
                                    ? { version }
                                    : { version, ipl: EMPTY_FILE_VALUE },
                                );
                              }}
                            >
                              <option value="">{t('Select version')}</option>
                              {versions.map((v) => (
                                <option key={v.id} value={v.id}>
                                  {v.legacy ? t(':name (Legacy)', { name: v.name }) : v.name}
                                </option>
                              ))}
                            </Select>
                          </FormGroup>
                      ),
                      ipl: needsIpl && (
                            <div className="d-flex align-items-center justify-content-center">
                              <FormGroup
                                label={assetLabel('document', t('Music Usage License (IPL)'))}
                                required
                                error={fieldError('ipl')}
                                helpText={t('Required because this release is not an original version.')}
                              >
                                <FileDropzone
                                  label={t('Upload IPL')}
                                  accept=".pdf,.jpg,.jpeg,.png"
                                  icon={sfIcon('document')}
                                  value={formData.ipl}
                                  onChange={handleIplSelect}
                                />
                              </FormGroup>
                            </div>
                          ),
                      label: (
                          <FormGroup label={assetLabel('layers', t('Record Label'))} error={fieldError('recordlabel')} required>
                            <Input
                              value={formData.recordlabel}
                              error={Boolean(fieldError('recordlabel'))}
                              onChange={(e) => updateFormData({ recordlabel: e.target.value })}
                              placeholder={t('Independent or label name')}
                            />
                          </FormGroup>
                      ),
                    }}
                  />
                </div>
              </>
            )}
          </div>
        </div>
      </div>
      )}

    </div>
  );
};
