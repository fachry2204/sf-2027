import React from 'react';
import { useUploadActivity } from '../hooks/useTrackUpload';
import { t } from '../lib/i18n';

/**
 * Covers the whole page while any track upload runs. Leaving mid-upload, or
 * saving before the chunks merge, persists a track without its audio — so the
 * customer waits here instead. Deliberately has no close button.
 */
export const UploadBlockingModal: React.FC = () => {
  const { count, progress } = useUploadActivity();
  if (count === 0) return null;

  const percent = Math.round(progress * 100);

  return (
    <div
      className="modal d-block bg-dark bg-opacity-50"
      style={{ zIndex: 2000 }}
      role="dialog"
      aria-modal="true"
      aria-labelledby="upload-blocking-title"
    >
      <div className="modal-dialog modal-dialog-centered">
        <div className="modal-content shadow-lg border-0 rounded-4 p-4 text-center">
          <div className="spinner-border text-primary mx-auto mb-3" aria-hidden="true" />
          <h3 id="upload-blocking-title" className="h5 fw-bold mb-1">{t('Uploading track audio')}</h3>
          <p className="text-muted small mb-3">
            {t('Keep this page open until it finishes. Closing or leaving now will lose the upload.')}
          </p>
          <div
            className="progress"
            style={{ height: '8px' }}
            role="progressbar"
            aria-valuenow={percent}
            aria-valuemin={0}
            aria-valuemax={100}
          >
            <div className="progress-bar progress-bar-striped progress-bar-animated" style={{ width: `${percent}%` }} />
          </div>
          <small className="text-muted mt-2">
            {count > 1
              ? t(':count uploads · :percent%', { count, percent })
              : t('Uploading… :percent%', { percent })}
          </small>
        </div>
      </div>
    </div>
  );
};
