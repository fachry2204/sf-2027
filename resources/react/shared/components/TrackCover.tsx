import React from 'react';
import { Music } from 'lucide-react';
import type { TrackSummary } from '../types/common';

/** Cover thumbnail with a music-icon fallback when the track has no cover. */
export const TrackCover: React.FC<{ track: TrackSummary }> = ({ track }) =>
  track.coverUrl ? (
    <img
      src={track.coverUrl}
      alt=""
      className="rounded flex-shrink-0 object-fit-cover"
      style={{ width: '48px', height: '48px' }}
      loading="lazy"
    />
  ) : (
    <div
      className="bg-light rounded d-flex align-items-center justify-content-center flex-shrink-0"
      style={{ width: '48px', height: '48px' }}
    >
      <Music size={16} className="text-secondary" />
    </div>
  );
