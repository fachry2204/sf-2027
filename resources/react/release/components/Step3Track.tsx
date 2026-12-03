import React, { useState } from 'react';
import { Plus } from 'lucide-react';
import type { ReleaseData, Track } from '../types/release';
import { createEmptyTrack, existingTrackFromSummary } from '../utils';
import type { Scope, TrackSummary } from '../../shared/types/common';
import { TrackForm } from './TrackForm';
import { ExistingTrackCard } from './ExistingTrackCard';
import { AddTrackModal } from './AddTrackModal';
import { t } from '../../shared/lib/i18n';

export const Step3Track = ({
  formData,
  updateFormData,
  updateTrack,
  fieldError,
  scopedErrors,
  allowAdd = true,
  scope = 'customer',
  profileId = null,
}: {
  formData: ReleaseData;
  updateFormData: (data: Partial<ReleaseData>) => void;
  updateTrack: (index: number, updates: Partial<Track>) => void;
  fieldError: (key: string) => string | undefined;
  scopedErrors: (prefix: string) => Record<string, string[]>;
  /** Singles hold exactly one track, so the add button and modal are hidden. */
  allowAdd?: boolean;
  scope?: Scope;
  profileId?: number | null;
}) => {
  const [addModalOpen, setAddModalOpen] = useState(false);

  const appendTrack = (track: Track) => updateFormData({ tracks: [...formData.tracks, track] });

  const handleAddNew = () => appendTrack(createEmptyTrack());
  const handleAddExisting = (summary: TrackSummary) =>
    appendTrack({ ...createEmptyTrack(), ...existingTrackFromSummary(summary) });

  return (
    <div className="d-flex flex-column gap-4 align-items-center">
      {allowAdd && (
        <div style={{ maxWidth: '800px', width: 'stretch' }}>
          <h2 className="h4 fw-bold">{t('Track Information')}</h2>
          <p className="text-muted small m-0">
            {t('Add each track on the release, with its audio, credits and songwriters.')}
          </p>
        </div>
      )}

      <div className="d-flex flex-column align-items-center" style={{ maxWidth: '800px', width: 'stretch' }}>
        {formData.tracks.map((track, index) => {
          const moveTrack = (dir: -1 | 1) => {
            const target = index + dir;
            if (target < 0 || target >= formData.tracks.length) return;
            const reordered = [...formData.tracks];
            [reordered[index], reordered[target]] = [reordered[target], reordered[index]];
            updateFormData({ tracks: reordered });
          };

          if (track.isExisting) {
            return (
              <ExistingTrackCard
                key={track.uid}
                track={track}
                index={index}
                canMoveUp={index > 0}
                canMoveDown={index < formData.tracks.length - 1}
                onMoveUp={allowAdd ? () => moveTrack(-1) : undefined}
                onMoveDown={allowAdd ? () => moveTrack(1) : undefined}
                onRemove={
                  allowAdd && formData.tracks.length > 1
                    ? () => updateFormData({ tracks: formData.tracks.filter((_, i) => i !== index) })
                    : undefined
                }
              />
            );
          }

          return (
            <TrackForm
              key={track.uid}
              track={track}
              index={index}
              releaseType={formData.type}
              updateTrack={updateTrack}
              fieldError={fieldError}
              scopedErrors={scopedErrors}
              onMoveUp={allowAdd ? () => moveTrack(-1) : undefined}
              onMoveDown={allowAdd ? () => moveTrack(1) : undefined}
              canMoveUp={index > 0}
              canMoveDown={index < formData.tracks.length - 1}
              removeTrack={
                allowAdd && formData.tracks.length > 1
                  ? (index) => updateFormData({ tracks: formData.tracks.filter((_, i) => i !== index) })
                  : undefined
              }
              scope={scope}
              profileId={profileId}
            />
          );
        })}
      </div>

      {allowAdd && (
        <>
          <button
            type="button"
            onClick={() => setAddModalOpen(true)}
            className="btn btn-primary d-flex align-items-center gap-2 fw-bold px-4 py-2"
          >
            <Plus size={18} strokeWidth={3} /> {t('Add Track')}
          </button>

          <AddTrackModal
            open={addModalOpen}
            onClose={() => setAddModalOpen(false)}
            onAddNew={handleAddNew}
            onAddExisting={handleAddExisting}
            scope={scope}
            profileId={profileId}
          />
        </>
      )}
    </div>
  );
};
