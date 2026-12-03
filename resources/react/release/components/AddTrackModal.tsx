import React, { useEffect, useState } from 'react';
import { FilePlus2, FolderSearch, RefreshCw } from 'lucide-react';
import { getAvailableTracks, refreshAvailableTracks } from '../../shared/api/releaseApi';
import { SearchablePicker } from '../../shared/components/SearchablePicker';
import { TrackCover } from '../../shared/components/TrackCover';
import type { Scope, TrackSummary } from '../../shared/types/common';
import { t } from '../../shared/lib/i18n';

export interface AddTrackModalProps {
  open: boolean;
  onClose: () => void;
  /** Append a blank new track and close. */
  onAddNew: () => void;
  /** Append an attached existing track and close. */
  onAddExisting: (t: TrackSummary) => void;
  /** Which route group the catalog fetch hits: 'customer' or 'admin'. */
  scope?: Scope;
  /**
   * Admin scope only: the customer the release belongs to, so the catalog shown
   * is theirs and not the staff member's. Null in customer scope.
   */
  profileId?: number | null;
}

const formatDuration = (m: number, s: number) => `${m}:${String(s).padStart(2, '0')}`;

type Stage = 'source' | 'existing';

/**
 * Add-track modal for the release wizard Step 3.
 *
 * Two-stage state machine: choose a source (Create/Upload New | Select Existing),
 * then — for existing — pick from the cached catalog via the shared SearchablePicker.
 * Resets to the source stage each open. Appending is the parent's job; this modal
 * only reports intent via onAddNew / onAddExisting.
 */
export const AddTrackModal: React.FC<AddTrackModalProps> = ({
  open, onClose, onAddNew, onAddExisting, scope = 'customer', profileId = null,
}) => {
  const [stage, setStage] = useState<Stage>('source');
  const [tracks, setTracks] = useState<TrackSummary[]>([]);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);

  // Reset to the source stage each open.
  useEffect(() => {
    if (open) setStage('source');
  }, [open]);

  // Fetch the catalog once, the first time the modal opens. The module-scope
  // cache (prefetched at boot) makes later opens resolve instantly; only the
  // explicit Retry re-fetches (bypassing the cache).
  const [fetched, setFetched] = useState(false);
  const loadTracks = () => {
    setError(null);
    setLoading(true);
    getAvailableTracks(scope, profileId)
      .then((result) => setTracks(result))
      .catch(() => setError(t('Could not load your catalog. Please try again.')))
      .finally(() => setLoading(false));
  };

  useEffect(() => {
    if (open && !fetched) {
      setFetched(true);
      loadTracks();
    }
  }, [open, fetched]);

  // Switching customer invalidates what was fetched for the previous one.
  useEffect(() => {
    setFetched(false);
  }, [profileId]);

  if (!open) return null;

  return (
    <div className="modal d-block bg-dark bg-opacity-50" tabIndex={-1} onClick={onClose}>
      <div className="modal-dialog modal-dialog-centered" onClick={(e) => e.stopPropagation()}>
        <div className="modal-content shadow-lg border-0 rounded-4 p-4">
          <h3 className="h5 fw-bold mb-1">{t('Add Track')}</h3>
          <p className="text-muted small mb-4">
            {t('Create a brand-new track, or reuse a recording already in your catalog.')}
          </p>

          {stage === 'source' ? (
            <div className="d-flex flex-column gap-3">
              <button
                type="button"
                onClick={() => {
                  onAddNew();
                  onClose();
                }}
                className="d-flex align-items-center gap-3 p-3 border rounded text-start"
              >
                <FilePlus2 size={20} className="text-primary flex-shrink-0" />
                <span>
                  <span className="fw-bold d-block">{t('Create / Upload New Track')}</span>
                  <span className="text-muted small">
                    {t('Add a brand-new recording with its own metadata, audio and credits.')}
                  </span>
                </span>
              </button>

              <button
                type="button"
                onClick={() => setStage('existing')}
                className="d-flex align-items-center gap-3 p-3 border rounded text-start"
              >
                <FolderSearch size={20} className="text-primary flex-shrink-0" />
                <span>
                  <span className="fw-bold d-block">{t('Select Existing Track')}</span>
                  <span className="text-muted small">
                    {t('Reuse a recording already in your catalog — for re-releases and compilations.')}
                  </span>
                </span>
              </button>
            </div>
          ) : (
            <div>
              {error ? (
                <div className="alert alert-danger mb-0 d-flex align-items-center justify-content-between">
                  <span className="small mb-0">{error}</span>
                  <button
                    type="button"
                    onClick={loadTracks}
                    className="btn btn-sm btn-outline-danger d-flex align-items-center gap-1"
                  >
                    <RefreshCw size={14} /> {t('Retry')}
                  </button>
                </div>
              ) : (
                <>
                  <p className="text-muted small mb-2">{t('Search your catalog by track name or ISRC.')}</p>
                  <SearchablePicker<TrackSummary>
                    items={tracks}
                    loading={loading}
                    getKey={(item) => item.id}
                    getLabel={(item) => item.title}
                    getSearchText={(item) => item.isrc ?? ''}
                    value={null}
                    onSelect={(item) => {
                      onAddExisting(item);
                      onClose();
                    }}
                    placeholder={t('Select a track…')}
                    searchPlaceholder={t('Search by track name or ISRC…')}
                    emptyMessage={t('No tracks match your search.')}
                    renderOption={(track) => (
                      <div className="d-flex align-items-center gap-2">
                        <TrackCover track={track} />
                        <div className="flex-grow-1">
                          <h6 className="fw-bold mb-0 small">{track.title}</h6>
                          <p className="small text-muted mb-0 fw-bold">
                            {track.performer}
                            {(track.duration_minute > 0 || track.duration_second > 0) &&
                              ` · ${formatDuration(track.duration_minute, track.duration_second)}`}
                            {track.isrc && <span className="ms-1">· {track.isrc}</span>}
                          </p>
                        </div>
                      </div>
                    )}
                  />
                  {tracks.length === 0 && !loading && (
                    <p className="text-muted small fst-italic mt-3 mb-0">
                      {t('No existing tracks available — tracks you have already delivered will appear here.')}
                    </p>
                  )}
                </>
              )}
            </div>
          )}

          <div className="d-flex justify-content-end mt-4">
            <button type="button" onClick={onClose} className="btn btn-outline-secondary btn-sm fw-bold">
              {t('Cancel')}
            </button>
          </div>
        </div>
      </div>
    </div>
  );
};
