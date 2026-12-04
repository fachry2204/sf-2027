import React from 'react';
import { ArtistManager } from '../../shared/components/ArtistManager';
import { t } from '../../shared/lib/i18n';
import type { Track } from '../types/release';

/** Primary and featuring artists of one track. */
export const ArtistCredits = ({ track, onChange }: { track: Track; onChange: (updates: Partial<Track>) => void }) => (
  <>
    <ArtistManager
      title={t('Primary Artists')}
      icon="crown"
      desc={t('Main artists of this release (the primary performer on every platform).')}
      artists={track.primaryartists}
      onChange={(primaryartists) => onChange({ primaryartists })}
    />
    <ArtistManager
      title={t('Featured Artists')}
      icon="star"
      desc={t('Supporting, featuring or collaborating artists on this release.')}
      artists={track.featuredartists}
      onChange={(featuredartists) => onChange({ featuredartists })}
    />
  </>
);
