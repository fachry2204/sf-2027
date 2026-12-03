import React, { useState } from 'react';
import { ChevronDown, ChevronRight, ChevronUp } from 'lucide-react';
import type { ReleaseType, Track } from '../types/release';
import type { Scope } from '../../shared/types/common';

import { TrackFormContent } from './TrackFormContent';
import { t } from '../../shared/lib/i18n';

export interface TrackFormProps {
  track: Track;
  index: number;
  releaseType: ReleaseType;
  updateTrack: (index: number, updates: Partial<Track>) => void;
  removeTrack?: (index: number) => void;
  /** Reorder controls; rendered only when provided. */
  onMoveUp?: () => void;
  onMoveDown?: () => void;
  canMoveUp?: boolean;
  canMoveDown?: boolean;
  fieldError: (key: string) => string | undefined;
  scopedErrors: (prefix: string) => Record<string, string[]>;
  /** Which route group the split-sheet listing hits: 'customer' or 'admin'. */
  scope?: Scope;
  /**
   * Admin scope only: the customer the release belongs to, so the sheets shown
   * are theirs and not the staff member's. Null in customer scope.
   */
  profileId?: number | null;
}

const formatDuration = (seconds: number) =>
  `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;

export const TrackForm: React.FC<TrackFormProps> = ({
  track,
  index,
  releaseType,
  updateTrack,
  removeTrack,
  onMoveUp,
  onMoveDown,
  canMoveUp,
  canMoveDown,
  fieldError,
  scopedErrors,
  scope = 'customer',
  profileId = null,
}) => {
  // Singles embed the track form on the details step — keep it open there.
  // Albums list tracks on Step 3 with accordions CLOSED by default, so picking
  // an existing track does not auto-fire its catalog fetch until expanded.
  const [expanded, setExpanded] = useState(releaseType === 'single');

  // Subgenres are scoped to the chosen genre; ?current= keeps a retired one
  // selectable on a track that already holds it.

  const set = (updates: Partial<Track>) => updateTrack(index, updates);
  const err = (field: string) => fieldError(`tracks.${index}.${field}`);

  return (
    <div className="card mb-3 shadow-sm border-0" style={{ maxWidth: '800px', width: 'stretch' }}>
      <div
        className="card-header d-flex align-items-center justify-content-between py-3"
        style={{ cursor: 'pointer' }}
        onClick={() => setExpanded(!expanded)}
      >
        <div className="d-flex align-items-center gap-3">
          <div
            className="rounded-circle bg-light border d-flex align-items-center justify-content-center fw-bold shadow-sm"
            style={{ width: '32px', height: '32px' }}
          >
            {index + 1}
          </div>
          <div>
            <h6 className="mb-0 fw-bold">{track.title || t('Untitled Track')}</h6>
            <small className="text-muted fw-bold">
              {track.duration > 0 ? formatDuration(track.duration) : t('No audio uploaded')}
            </small>
          </div>
        </div>

        <div className="d-flex align-items-center gap-2">
          {(onMoveUp || onMoveDown) && (
            <>
              <button
                type="button"
                onClick={(e) => {
                  e.stopPropagation();
                  onMoveUp?.();
                }}
                disabled={!canMoveUp}
                className="btn btn-outline-secondary btn-sm p-1 d-flex align-items-center justify-content-center border-0"
                title={t('Move track up')}
              >
                <ChevronUp size={16} />
              </button>
              <button
                type="button"
                onClick={(e) => {
                  e.stopPropagation();
                  onMoveDown?.();
                }}
                disabled={!canMoveDown}
                className="btn btn-outline-secondary btn-sm p-1 d-flex align-items-center justify-content-center border-0"
                title={t('Move track down')}
              >
                <ChevronDown size={16} />
              </button>
            </>
          )}
          {removeTrack && (
            <button
              type="button"
              onClick={(e) => {
                e.stopPropagation();
                removeTrack(index);
              }}
              className="btn btn-link text-danger text-decoration-none fw-bold p-0 small"
            >
              {t('Remove')}
            </button>
          )}
          <div style={{ transform: expanded ? 'rotate(90deg)' : 'none', transition: 'transform 0.2s' }}>
            <ChevronRight size={20} className="text-secondary" />
          </div>
        </div>
      </div>

      {expanded && (
        <div className="card-body p-4">
          <TrackFormContent
            type={releaseType}
            track={track}
            index={index}
            set={set}
            err={err}
            scopedErrors={scopedErrors}
            scope={scope}
            profileId={profileId}
          />
        </div>
      )}
    </div>
  );
};
