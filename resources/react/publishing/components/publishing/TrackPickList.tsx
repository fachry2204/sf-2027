import React, { useState } from 'react';
import { CheckCircle2, Info } from 'lucide-react';
import type { TrackSummary } from '../../../shared/types/common';
import { TrackCover } from '../../../shared/components/TrackCover';
import { useBootstrap } from '../../../shared/context/BootstrapContext';
import { TrackDetailsModal } from './TrackDetailsModal';
import { trackUnavailableReason } from '../../trackAvailability';
import { t } from '../../../shared/lib/i18n';

/**
 * Single-select track list, partitioned into selectable and unavailable.
 *
 * Extracted because options 1 and 2 each carried their own copy of this markup.
 * The partition is the "show who holds the lock" affordance from
 * docs/brainstorms/2026-08-06-publishing-request-flow.md §8: an unavailable track
 * is shown WITH ITS REASON rather than hidden, so the user understands why they
 * cannot pick it instead of assuming the catalog is incomplete.
 */

/** Identity across both source tables, which number independently. */
export const recordingKey = (t: Pick<TrackSummary, 'kind' | 'id'>) => `${t.kind}:${t.id}`;

export interface TrackPickListProps {
  tracks: TrackSummary[];
  /** `${kind}:${id}` of the current selection, or null. */
  selectedKey: string | null;
  onSelect: (track: TrackSummary) => void;
  emptyMessage?: string;
}

const formatDuration = (m: number, s: number) => `${m}:${String(s).padStart(2, '0')}`;

export const TrackPickList: React.FC<TrackPickListProps> = ({
  tracks,
  selectedKey,
  onSelect,
  emptyMessage = t('No tracks found for this release.'),
}) => {
  const [details, setDetails] = useState<TrackSummary | null>(null);
  const { requestedTrackIds } = useBootstrap();

  const available = tracks.filter((track) => trackUnavailableReason(track, requestedTrackIds) === null);
  const unavailable = tracks.filter((track) => trackUnavailableReason(track, requestedTrackIds) !== null);

  if (tracks.length === 0) {
    return (
      <p className="text-center py-4 text-muted border rounded mb-0" style={{ borderStyle: 'dashed' }}>
        {emptyMessage}
      </p>
    );
  }

  return (
    <div className="d-flex flex-column gap-3">
      {available.length > 0 && (
        <div>
          <p className="text-muted fw-bold text-uppercase mb-2" style={{ fontSize: '10px' }}>
            {t('Available tracks')}
          </p>
          <div className="d-flex flex-column gap-2">
            {available.map((track) => {
              const selected = recordingKey(track) === selectedKey;
              return (
                <button
                  type="button"
                  key={recordingKey(track)}
                  onClick={() => onSelect(track)}
                  className={`d-flex align-items-center justify-content-between gap-3 p-3 border rounded text-start w-100 ${selected && 'border-primary bg-primary bg-opacity-10'}`}
                >
                  <span className="d-flex align-items-center gap-3">
                    <TrackCover track={track} />
                    <span>
                      <span className="fw-bold d-block small">{track.title}</span>
                      <span className="text-muted" style={{ fontSize: '12px' }}>
                        {track.performer}
                        {track.isrc && ` · ${track.isrc}`}
                        {(track.duration_minute > 0 || track.duration_second > 0) &&
                          ` · ${formatDuration(track.duration_minute, track.duration_second)}`}
                      </span>
                    </span>
                  </span>

                  <span className="d-flex align-items-center gap-2 flex-shrink-0">
                    {track.splitSheet?.state === 'established' && (
                      <span className="badge bg-success-subtle text-success-emphasis border border-success-subtle">
                        {t('Established split')}
                      </span>
                    )}
                    <span
                      role="button"
                      tabIndex={0}
                      title={t('View track details')}
                      className="text-secondary d-flex align-items-center"
                      onClick={(e) => {
                        e.stopPropagation();
                        setDetails(track);
                      }}
                      onKeyDown={(e) => {
                        if (e.key === 'Enter' || e.key === ' ') {
                          e.stopPropagation();
                          setDetails(track);
                        }
                      }}
                    >
                      <Info size={16} />
                    </span>
                    {selected && <CheckCircle2 size={18} className="text-primary" />}
                  </span>
                </button>
              );
            })}
          </div>
        </div>
      )}

      {unavailable.length > 0 && (
        <div>
          <p className="text-muted fw-bold text-uppercase mb-2" style={{ fontSize: '10px' }}>
            {t('Unavailable')}
          </p>
          <div className="d-flex flex-column gap-2">
            {unavailable.map((track) => (
              <div
                key={recordingKey(track)}
                className="d-flex align-items-center justify-content-between gap-3 p-3 border rounded bg-light opacity-75"
              >
                <span className="d-flex align-items-center gap-3">
                  <TrackCover track={track} />
                  <span>
                    <span className="fw-bold d-block small">{track.title}</span>
                    <span className="text-muted" style={{ fontSize: '12px' }}>
                      {trackUnavailableReason(track, requestedTrackIds)}
                    </span>
                  </span>
                </span>

                <button
                  type="button"
                  title={t('View track details')}
                  className="btn btn-link text-secondary p-0 flex-shrink-0"
                  onClick={() => setDetails(track)}
                >
                  <Info size={16} />
                </button>
              </div>
            ))}
          </div>
        </div>
      )}

      {available.length === 0 && unavailable.length > 0 && (
        <div className="alert alert-warning py-2 small mb-0">
          {t('Every track here is unavailable. Pick another release, or enter the track manually.')}
        </div>
      )}

      <TrackDetailsModal track={details} isOpen={details !== null} onClose={() => setDetails(null)} />
    </div>
  );
};
