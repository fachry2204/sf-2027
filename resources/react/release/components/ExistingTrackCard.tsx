import React from 'react';
import { ChevronDown, ChevronRight, ChevronUp } from 'lucide-react';
import type { Track } from '../types/release';
import { t } from '../../shared/lib/i18n';
import { ExistingTrackDetails } from './ExistingTrackDetails';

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
  expanded: boolean;
  onToggle: () => void;
}

/**
 * Read-only card for a track attached from the catalog via "Select Existing Track".
 * Nothing on it is editable (the source row is the single source of truth); it
 * opens to a read-only summary.
 */
export const ExistingTrackCard: React.FC<ExistingTrackCardProps> = ({
  track,
  index,
  canMoveUp,
  canMoveDown,
  onMoveUp,
  onMoveDown,
  onRemove,
  expanded,
  onToggle,
}) => (
  <div className="card mb-3 shadow-sm border-0" style={{ width: '100%' }}>
    <div className="card-header d-flex align-items-center justify-content-between py-3" style={{ cursor: 'pointer' }} onClick={onToggle}>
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

      <div className="d-flex align-items-center gap-2" onClick={(e) => e.stopPropagation()}>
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
        <button type="button" onClick={onToggle} className="btn btn-link p-0" aria-expanded={expanded} aria-label={t('Existing track')}>
          <ChevronRight size={20} className="text-secondary" style={{ transform: expanded ? 'rotate(90deg)' : 'none', transition: 'transform 0.2s' }} />
        </button>
      </div>
    </div>
    {expanded && <div className="card-body p-0"><ExistingTrackDetails track={track} /></div>}
  </div>
);
