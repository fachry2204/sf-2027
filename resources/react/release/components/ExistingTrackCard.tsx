import React from 'react';
import { ChevronDown, ChevronUp } from 'lucide-react';
import type { Track } from '../types/release';
import { t } from '../../shared/lib/i18n';

const formatDuration = (seconds: number) =>
  seconds > 0 ? `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}` : '';

export interface ExistingTrackCardProps {
  track: Track;
  index: number;
  canMoveUp: boolean;
  canMoveDown: boolean;
  onMoveUp?: () => void;
  onMoveDown?: () => void;
  onRemove?: () => void;
}

/**
 * Read-only card for a track attached from the catalog via "Select Existing Track".
 * Nothing on it is editable — the source row is the single source of truth — so it
 * has no accordion and no form body.
 */
export const ExistingTrackCard: React.FC<ExistingTrackCardProps> = ({
  track,
  index,
  canMoveUp,
  canMoveDown,
  onMoveUp,
  onMoveDown,
  onRemove,
}) => (
  <div className="card mb-3 shadow-sm border-0" style={{ maxWidth: '800px', width: 'stretch' }}>
    <div className="card-header d-flex align-items-center justify-content-between py-3">
      <div className="d-flex align-items-center gap-3">
        <div
          className="rounded-circle bg-light border d-flex align-items-center justify-content-center fw-bold shadow-sm"
          style={{ width: '32px', height: '32px' }}
        >
          {index + 1}
        </div>
        <div>
          <h6 className="mb-0 fw-bold d-flex align-items-center gap-2">
            {track.title || t('Untitled Track')}
            <span className="badge bg-secondary bg-opacity-10 text-secondary border">{t('Existing track')}</span>
          </h6>
          <small className="text-muted fw-bold">
            {track.duration > 0 ? formatDuration(track.duration) : t('No audio duration')}
            {track.isrc ? ` · ${track.isrc}` : ''}
          </small>
        </div>
      </div>

      <div className="d-flex align-items-center gap-2">
        {(onMoveUp || onMoveDown) && (
          <>
            <button
              type="button"
              onClick={onMoveUp}
              disabled={!canMoveUp}
              className="btn btn-outline-secondary btn-sm p-1 d-flex align-items-center justify-content-center border-0"
              title={t('Move track up')}
            >
              <ChevronUp size={16} />
            </button>
            <button
              type="button"
              onClick={onMoveDown}
              disabled={!canMoveDown}
              className="btn btn-outline-secondary btn-sm p-1 d-flex align-items-center justify-content-center border-0"
              title={t('Move track down')}
            >
              <ChevronDown size={16} />
            </button>
          </>
        )}
        {onRemove && (
          <button
            type="button"
            onClick={onRemove}
            className="btn btn-link text-danger text-decoration-none fw-bold p-0 small"
          >
            {t('Remove')}
          </button>
        )}
      </div>
    </div>
  </div>
);
