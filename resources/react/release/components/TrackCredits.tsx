import React, { useEffect, useState } from 'react';
import { fetchContributorRoles, fetchProductionRoles } from '../../shared/api/commonApi';
import { SplitSheetPicker } from '../../shared/components/SplitSheetPicker';
import { useSplitSheets } from '../../shared/hooks/useSplitSheets';
import type { Option, Scope } from '../../shared/types/common';
import type { Track } from '../types/release';
import { ArtistManager } from '../../shared/components/ArtistManager';
import { ContributorManager } from './Managers';
import { t } from '../../shared/lib/i18n';

export interface TrackCreditsProps {
  track: Track;
  index: number;
  onChange: (updates: Partial<Track>) => void;
  scopedErrors: (prefix: string) => Record<string, string[]>;
  /** Which route group the split-sheet listing hits: 'customer' or 'admin'. */
  scope?: Scope;
  /**
   * Admin scope only: the customer the release belongs to, so the sheets shown
   * are theirs and not the staff member's. Null in customer scope.
   */
  profileId?: number | null;
}

/** Everyone credited on a track: artists, contributors, productions, songwriters. */
export const TrackCredits: React.FC<TrackCreditsProps> = ({
  track,
  index,
  onChange,
  scopedErrors,
  scope = 'customer',
  profileId = null,
}) => {
  const [contributorRoles, setContributorRoles] = useState<Option[]>([]);
  const [productionRoles, setProductionRoles] = useState<Option[]>([]);

  const { splitSheets, splitSheetsLoading, selectedSheetFor } = useSplitSheets({ mode: 'sheet', scope, profileId });
  const selectedSheet = selectedSheetFor(track.splitSheetId);

  useEffect(() => {
    fetchContributorRoles().then(setContributorRoles).catch(() => setContributorRoles([]));
    fetchProductionRoles().then(setProductionRoles).catch(() => setProductionRoles([]));
  }, []);

  return (
    <>
      <ArtistManager
        title={t('Primary Artists')}
        artists={track.primaryartists}
        onChange={(primaryartists) => onChange({ primaryartists })}
      />
      <ArtistManager
        title={t('Featured Artists')}
        artists={track.featuredartists}
        onChange={(featuredartists) => onChange({ featuredartists })}
      />
      <ContributorManager
        title={t('Contributors')}
        emptyText={t('No contributors added yet.')}
        entries={track.contributors}
        roles={contributorRoles}
        onChange={(contributors) => onChange({ contributors })}
      />
      <ContributorManager
        title={t('Productions')}
        emptyText={t('No productions added yet.')}
        entries={track.productions}
        roles={productionRoles}
        onChange={(productions) => onChange({ productions })}
      />

      <SplitSheetPicker
        source="release"
        title={t('Songwriters')}
        trackId={track.id}
        splitSheets={splitSheets}
        splitSheetsLoading={splitSheetsLoading}
        selectedSplitSheet={selectedSheet}
        selectedSplitSheetId={track.splitSheetId}
        songwriters={track.songwriters}
        requireOwnerFirst={false}
        allowSheetEditing={true}
        instrumental={track.instrumental}
        onSelectSplitSheet={(sheetId) => onChange({ splitSheetId: sheetId })}
        onChangeSongwriters={(songwriters) => onChange({ songwriters })}
        scopedErrors={(prefix) => scopedErrors(`tracks.${index}.${prefix}`)}
      />
    </>
  );
};
