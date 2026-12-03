import React, { useEffect, useMemo, useState } from 'react';
import {
  AlertCircle, Barcode, Calendar, CalendarClock, CheckCircle2, Disc, FileText, Gauge,
  Globe, Mic2, MicVocal, Music2, Music4, Tag, Users,
} from 'lucide-react';
import { useBootstrap } from '../../shared/context/BootstrapContext';
import { fetchSubgenres, fetchVersions } from '../../shared/api/commonApi';
import type { Option, SubgenreOption } from '../../shared/types/common';
import { requiresIpl, type ReleaseData, type Track } from '../types/release';
import { validateSubmit, type ValidationIssue } from '../validation';
import { ValidationIcon } from './ValidationIcon';
import { locale, t } from '../../shared/lib/i18n';

interface MetaRow {
  label: string;
  value: React.ReactNode;
  check?: React.ReactNode;
  icon?: React.ReactNode;
}

/** Small definition-grid row shared by the release and track metadata blocks. */
function MetaGrid({ rows }: { rows: MetaRow[] }) {
  return (
    <div className="row gx-3 gy-3">
      {rows.map((row, i) => (
        <div key={i} className="col-12 col-sm-6 col-lg-4">
          <div className="d-flex flex-column">
            <span
              className="text-muted fw-bold text-uppercase"
              style={{ fontSize: '10px', letterSpacing: '0.05em' }}
            >
              {row.label}
            </span>
            <span className="fw-bold d-flex align-items-center flex-wrap" style={{ fontSize: '13px' }}>
              {row.icon}
              {row.value}
              {row.check}
            </span>
          </div>
        </div>
      ))}
    </div>
  );
}

// English keeps the browser's own date order, as before translation; Indonesian is pinned.
const formatDate = (date: string) =>
  date ? new Date(date).toLocaleDateString(locale() === 'id' ? 'id-ID' : undefined) : '';

export const Step5Review = ({ formData }: { formData: ReleaseData }) => {
  const { genres, languages } = useBootstrap();
  const { valid, issues } = validateSubmit(formData);

  // Versions / subgenres are on-demand reference lookups. Resolve their names
  // here for display on the review rather than showing raw ids.
  const [versions, setVersions] = useState<Option[]>([]);
  const [subgenres, setSubgenres] = useState<SubgenreOption[]>([]);
  const [trackSubgenres, setTrackSubgenres] = useState<SubgenreOption[][]>([]);

  useEffect(() => {
    fetchVersions(formData.version).then(setVersions).catch(() => setVersions([]));
  }, [formData.version]);

  useEffect(() => {
    if (formData.genre == null) {
      setSubgenres([]);
      return;
    }
    fetchSubgenres(formData.genre, formData.subgenre).then(setSubgenres).catch(() => setSubgenres([]));
  }, [formData.genre, formData.subgenre]);

  // Resolve each track's subgenre list, keyed by its own genre/subgenre pair.
  // Keyed on the genre/subgenre VALUES, not the tracks array identity — the flat
  // admin form keeps this section mounted and re-renders it on every keystroke,
  // and an array-identity dep would re-fetch (and re-set state) for an
  // unchanged selection.
  const trackSubgenreKey = formData.tracks
    .map((track) => `${track.genre ?? ''}:${track.subgenre ?? ''}`)
    .join('|');

  useEffect(() => {
    let cancelled = false;
    Promise.all(
      formData.tracks.map((track) =>
        track.genre == null
          ? Promise.resolve<SubgenreOption[]>([])
          : fetchSubgenres(track.genre, track.subgenre).catch(() => []),
      ),
    ).then((lists) => {
      if (!cancelled) setTrackSubgenres(lists);
    });
    return () => {
      cancelled = true;
    };
  }, [trackSubgenreKey]);

  // The cover FileValue already carries the display URL (blob or server URL).
  const coverUrl = formData.cover.url;

  /** Issue lookup by field, scoped to a track when position is given. */
  const issueMap = useMemo(() => {
    const map = new Map<string, ValidationIssue>();
    for (const issue of issues) map.set(issue.field, issue);
    return map;
  }, [issues]);

  const check = (field: string) => {
    const issue = issueMap.get(field);
    return <ValidationIcon isValid={!issue} error={issue?.message} />;
  };
  const trackCheck = (index: number, field: string) => check(`tracks.${index}.${field}`);

  const genreName = genres.find((g) => g.id === formData.genre)?.name;
  const subgenreName = subgenres.find((s) => s.id === formData.subgenre)?.name;
  const versionName = versions.find((v) => v.id === formData.version)?.name;
  const languageName =
    languages.find((l) => l.code === formData.titlelang)?.name ?? formData.titlelang;
  const releasedDate = formData.released ? formData.releaseddate : null;
  const totalDuration = formData.tracks.reduce((sum, track) => sum + (track.duration || 0), 0);

  const trackGenreName = (track: Track) => genres.find((g) => g.id === track.genre)?.name;
  const trackLanguageName = (track: Track) =>
    languages.find((l) => l.code === track.titlelang)?.name ?? track.titlelang;
  const formatDuration = (seconds: number) =>
    seconds > 0
      ? `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`
      : '';

  const releaseMetaRows: MetaRow[] = [
    { label: t('Title Language'), value: languageName || '—', check: check('titlelang') },
    { label: t('Version'), value: versionName ?? '—', check: check('version') },
    {
      label: t('Record Label'),
      value: formData.recordlabel || t('No label assigned'),
      check: check('recordlabel'),
    },
    {
      label: 'ISRC', 
      value: formData.isrc || t('ISRC not provided'),
    },
    {
      label: t('Genre'),
      value: genreName || t('No genre selected'),
      check: check('genre'),
    },
    {
      label: t('Subgenre'),
      value: subgenreName ?? t('No subgenre selected'),
      check: check('subgenre'),
    },
    {
      label: t('Total Duration'),
      value: totalDuration > 0 ? formatDuration(totalDuration) : '—',
      icon: <Gauge size={13} className="me-1 text-muted" />,
    },
    {
      label: t('Release Date'),
      value: formData.releaseon ? formatDate(formData.releaseon) : t('No date set'),
      check: check('releaseon'),
      icon: <Calendar size={13} className="me-1 text-muted" />,
    },
  ];
  if (formData.released) {
    releaseMetaRows.push({
      label: t('Original Release Date'),
      value: releasedDate ? formatDate(releasedDate) : t('No date set'),
      check: check('releaseddate'),
      icon: <Calendar size={13} className="me-1 text-muted" />,
    });
  }
  if (formData.tiktok_ytmusic_rerelease_date) {
    releaseMetaRows.push({
      label: t('TikTok / YT Music Pre-release'),
      value: formatDate(formData.tiktok_ytmusic_rerelease_date),
      icon: <Calendar size={13} className="me-1 text-muted" />,
    });
  }
  if (requiresIpl(formData.version)) {
    releaseMetaRows.push({
      label: t('Music Usage License (IPL)'),
      value: formData.ipl.name || t('No file attached'),
      check: check('ipl'),
      icon: <FileText size={13} className="me-1 text-muted" />,
    });
  }

  return (
    <div className="d-flex flex-column gap-4 align-items-center">

      <div style={{ maxWidth: '800px', width: 'stretch' }}>
        <h2 className="h4 fw-bold">{t('Review & Submit')}</h2>
        <p className="text-muted small m-0">
          {t('Hover any red marker to see what is missing. Once submitted the release goes to review and can no longer be edited.')}
        </p>
      </div>

      {valid ? (
        <div style={{ maxWidth: '800px', width: 'stretch' }}>
          <div className="alert alert-success d-flex align-items-center gap-2 mb-0">
            <CheckCircle2 size={18} />
            <span className="fw-bold small">{t('Everything looks complete. Ready to submit.')}</span>
          </div>
        </div>
      ) : (
        <div style={{ maxWidth: '800px', width: 'stretch' }}>
          <div className="alert alert-warning d-flex align-items-center gap-2 mb-0">
            <AlertCircle size={18} />
            <span className="fw-bold small">
              {issues.length === 1
                ? t(':count item still need attention — marked below.', { count: issues.length })
                : t(':count items still need attention — marked below.', { count: issues.length })}
            </span>
          </div>
        </div>
      )}

      <div style={{ maxWidth: '800px', width: 'stretch' }}>

        {/* Album-style hero: the release as it will appear once delivered. */}
        <div
          className="position-relative bg-dark text-white rounded shadow-lg"
          style={{ minHeight: '300px' }}>

          {/* Blurred cover mask */}
          <div
            className="position-absolute top-0 start-0 w-100 h-100 rounded overflow-hidden"
            style={{ zIndex: 0 }}
          >
            {/* Blurred cover */}
            <div
              className="position-absolute w-100 h-100"
              style={{

                width: 'calc(100% + 40px)',
                height: 'calc(100% + 40px)',
                backgroundImage: coverUrl ? `url(${coverUrl})` : 'none',
                backgroundSize: 'cover',
                backgroundPosition: 'center',
                filter: 'blur(40px) brightness(0.4)',
              }}
            />
          </div>

          <div
            className="w-100 p-4 p-md-5 d-flex flex-column flex-md-row gap-4 align-items-md-end"
            style={{ zIndex: 2 }}
          >
            <div className="position-relative ms-auto me-auto">
              <div
                className="bg-secondary shadow flex-shrink-0 overflow-hidden"
                style={{ width: '200px', height: '200px', borderRadius: '8px' }}
              >
                {coverUrl ? (
                  <img src={coverUrl} alt={t('Cover')} className="w-100 h-100 object-fit-cover" />
                ) : (
                  <div className="w-100 h-100 d-flex align-items-center justify-content-center bg-secondary text-white-50">
                    <Disc size={64} />
                  </div>
                )}
              </div>

              <span className="d-flex align-items-center position-absolute" style={{ bottom: 5, right: 5 }}>
                {check('cover')}
              </span>
            </div>

            <div className="position-relative flex-grow-1 text-white">
              <span className="badge bg-white text-dark fw-bold text-uppercase mb-3 px-2 py-1 shadow-sm">
                {formData.type === 'single' ? t('Single') : t('Album/EP')}
              </span>
              {check('type')}

              <h1
                className="display-5 fw-bold mb-2 d-flex align-items-center flex-wrap text-white"
                style={{ letterSpacing: '-0.02em' }}
              >
                {formData.title || t('Untitled Release')}
                {check('title')}
              </h1>

              <div className="d-flex align-items-center flex-wrap mb-3 fw-bold fs-5">
                {formData.primaryartists.length > 0 ? (
                  <span>{formData.primaryartists.map((a) => a.name).filter(Boolean).join(', ')}</span>
                ) : (
                  <span className="text-white-50">{t('Unknown Artist')}</span>
                )}
                {check('primaryartists')}

              </div>

              <div className="d-flex align-items-center flex-wrap gap-3 text-white-50 small fw-bold">
                <span className="d-flex align-items-center">
                  <Music2 size={14} className="me-1" />
                  {formData.tracks.length === 1
                    ? t(':count track', { count: formData.tracks.length })
                    : t(':count tracks', { count: formData.tracks.length })}
                  {check('tracks')}
                </span>
              </div>
            </div>
          </div>
        </div>

      </div>

      {/* Full release metadata, shown after the hero. */}
      <div style={{ maxWidth: '800px', width: 'stretch' }} >
        <h5 className="fw-bold mb-3 border-bottom pb-2">{t('Release Metadata')}</h5>
        <div className="p-4">
          <MetaGrid rows={releaseMetaRows} />
        </div>
      </div>

      <div style={{ maxWidth: '800px', width: 'stretch' }}>
        <h5 className="fw-bold mb-3 border-bottom pb-2">{t('Tracklist')}</h5>

        {formData.tracks.length === 0 ? (
          <p className="text-muted small">{t('No tracks added.')}</p>
        ) : (
          <div className="list-group list-group-flush border-bottom">
            {formData.tracks.map((track, index) => {
              const subgenreList = trackSubgenres[index] ?? [];
              const trackSubgenre = subgenreList.find((s) => s.id === track.subgenre)?.name;

              return (
                <div key={track.uid} className="list-group-item bg-transparent mb-4">
                  {/* Discography-style header row. */}
                  <div className="d-flex align-items-start mb-3">
                    <div
                      className="rounded-circle bg-light border d-flex align-items-center justify-content-center fw-bold shadow-sm"
                      style={{ width: '32px', height: '32px' }}
                    >
                      {index + 1}
                    </div>

                    <div className="flex-grow-1 ms-3">
                      <h6 className="mb-0 fw-bold d-flex align-items-center flex-wrap">
                        {track.title || t('Track :position', { position: index + 1 })}
                        {!track.isExisting && trackCheck(index, 'title')}

                        {track.isExisting && (
                          <span className="badge bg-secondary bg-opacity-10 text-secondary border ms-2">
                            {t('Existing track')}
                          </span>
                        )}
                        {track.explicit === 'explicit' && (
                          <span className="badge bg-danger text-uppercase ms-2" style={{ fontSize: '9px' }}>
                            E
                          </span>
                        )}
                        {track.explicit === 'clean' && (
                          <span className="badge bg-secondary text-uppercase ms-2" style={{ fontSize: '9px' }}>
                            {t('Clean')}
                          </span>
                        )}
                      </h6>

                      <div className="small text-muted fw-bold d-flex align-items-center flex-wrap mt-1">
                        <Mic2 size={12} className="me-1" />
                        {track.primaryartists.map((a) => a.name).filter(Boolean).join(', ') || t('Unknown') }
                        {!track.isExisting && trackCheck(index, 'primaryartists')}

                        {formatDuration(track.duration) && (
                          <span className="ms-2 text-muted">{formatDuration(track.duration)}</span>
                        )}
                      </div>

                    </div>
                  </div>
                  {!track.isExisting && (
                    <MetaGrid
                      rows={[
                        {
                          label: t('Title Language'),
                          value: trackLanguageName(track) || '—',
                          check: trackCheck(index, 'titlelang'),
                        },
                        {
                          label: t('Audio Files'),
                          value: track.fullAudio.temp || track.fullAudio.url ? t('Audio file provided') : t('No audio file provided'),
                          check: trackCheck(index, 'fullAudio'),
                          icon: <Music2 size={13} className="me-1 text-muted" />,
                        },
                        {
                          label: t('TikTok Reference'),
                          value: track.trimmedAudio.temp || track.trimmedAudio.url ? t('Audio file provided') : t('No audio file provided'),
                          check: trackCheck(index, 'trimmedAudio'),
                          icon: <Music2 size={13} className="me-1 text-muted" />,
                        },
                        {
                          label: t('Genre'),
                          value: trackGenreName(track) || t('No genre selected'),
                          check: trackCheck(index, 'genre'),
                        },
                        {
                          label: t('Subgenre'),
                          value: trackSubgenre ?? t('No subgenre selected'),
                          check: trackCheck(index, 'subgenre'),
                        },
                        {
                          label: t('Featured Artists'),
                          value:
                            track.featuredartists.map((a) => a.name).filter(Boolean).join(', ') ||
                            t('No featured artist'),
                          check: trackCheck(index, 'featuredartists'),
                        },
                        { label: t('Instrumental'), value: track.instrumental ? t('Yes') : t('No') },
                        ...(track.instrumental
                          ? []
                          : [
                            {
                              label: t('Lyrics Language'),
                              value:
                                languages.find((l) => l.code === track.lyriclang)?.name ??
                                track.lyriclang,
                              check: trackCheck(index, 'lyriclang'),
                            },
                            {
                              label: t('Lyrics'),
                              value: track.lyrics ? t('Lyrics provided') : t('No lyrics'),
                              check: trackCheck(index, 'lyrics'),
                            },
                            {
                              label: t('Explicit'),
                              value:
                                track.explicit === 'explicit'
                                  ? t('Explicit')
                                  : track.explicit === 'clean'
                                    ? t('Clean')
                                    : t('Not explicit'),
                              check: trackCheck(index, 'explicit'),
                            },
                          ]),
                        {
                          label: 'ISRC',
                          value: track.isrc || t('ISRC not provided'),
                        },
                        {
                          label: 'ISWC',
                          value: track.iswc || t('ISWC not provided'),
                        },
                        {
                          label: t('Songwriters'),
                          value:
                            track.songwriters.map((w) => w.name).filter(Boolean).join(', ') ||
                            t('No songwriter provided'),
                          check: trackCheck(index, 'songwriters'),
                        },
                        {
                          label: t('Contributors'),
                          value:
                            track.contributors.map((c) => c.name).filter(Boolean).join(', ') ||
                            t('No contributor provided'),
                          check: trackCheck(index, 'contributors'),
                        },
                        {
                          label: t('Production'),
                          value:
                            track.productions.map((p) => p.name).filter(Boolean).join(', ') ||
                            t('No production provided'),
                          check: trackCheck(index, 'productions'),
                        },
                      ]}
                    />
                  )}
                </div>
              );
            })}
          </div>
        )}
      </div>
    </div >
  );
};
