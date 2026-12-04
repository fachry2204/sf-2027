import React, { useEffect, useState } from 'react';
import { sfIcon } from '../../shared/components/SfIcon';
import { useBootstrap } from '../../shared/context/BootstrapContext';
import { fetchSubgenres } from '../../shared/api/commonApi';
import type { Track } from '../types/release';
import { t } from '../../shared/lib/i18n';

export interface MetaRow {
  icon: string;
  label: string;
  value: React.ReactNode;
  check?: React.ReactNode;
}

export const Icon = ({ name, size = 22 }: { name: string; size?: number }) => {
  const Svg = sfIcon(name);
  return <Svg size={size} />;
};

/** Icon, label and value cells shared by the release and track metadata blocks. */
export function MetaGrid({ rows }: { rows: MetaRow[] }) {
  return (
    <div className="sf-rv-grid">
      {rows.map((row) => (
        <div key={row.label} className="sf-rv-cell">
          <Icon name={row.icon} />
          <div>
            <div className="sf-rv-label">{row.label}</div>
            <div className="sf-rv-value">{row.value}{row.check}</div>
          </div>
        </div>
      ))}
    </div>
  );
}

/** A catalogue track is read-only: show what is known about it, with no pass/fail marks. */
export const ExistingTrackDetails = ({ track }: { track: Track }) => {
  const { genres, languages } = useBootstrap();
  const [subgenre, setSubgenre] = useState<string>();

  useEffect(() => {
    let cancelled = false;
    if (track.genre == null) return;
    fetchSubgenres(track.genre, track.subgenre)
      .then((list) => { if (!cancelled) setSubgenre(list.find((s) => s.id === track.subgenre)?.name); })
      .catch(() => {});
    return () => { cancelled = true; };
  }, [track.genre, track.subgenre]);

  const names = (list: { name?: string }[]) => list.map((p) => p.name).filter(Boolean).join(', ');
  const seconds = track.duration;
  const rows = ([
    ['clock', t('Total Duration'), seconds > 0 ? `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}` : ''],
    ['language', t('Title Language'), languages.find((l) => l.code === track.titlelang)?.name ?? track.titlelang],
    ['tag', t('Genre'), genres.find((g) => g.id === track.genre)?.name],
    ['shapes', t('Subgenre'), subgenre],
    ['star', t('Featured Artists'), names(track.featuredartists)],
    ['tune', t('Instrumental'), track.instrumental ? t('Yes') : t('No')],
    ['document', t('Lyrics'), track.lyrics ? t('Lyrics provided') : ''],
    ['barcode', 'ISRC', track.isrc],
    ['verified', 'ISWC', track.iswc],
    ['pencil', t('Songwriters'), names(track.songwriters)],
    ['group', t('Contributors'), names(track.contributors)],
    ['settings', t('Production'), names(track.productions)],
  ] as const)
    .filter(([, , value]) => value)
    .map(([icon, label, value]) => ({ icon, label, value }));

  return (
    <div className="sf-rv">
      <MetaGrid rows={rows} />
      <p className="small text-muted px-3 py-2 m-0">{t('This track comes from your catalogue and cannot be edited here.')}</p>
    </div>
  );
};
