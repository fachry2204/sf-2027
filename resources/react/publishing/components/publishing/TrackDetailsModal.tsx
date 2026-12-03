import React from 'react';
import { CheckCircle2, Clock, Code, FileSpreadsheet, Lock, Music, Tag } from 'lucide-react';
import { useBootstrap } from '../../../shared/context/BootstrapContext';
import type { TrackSummary } from '../../../shared/types/common';
import { t } from '../../../shared/lib/i18n';

interface TrackDetailsModalProps {
  track: TrackSummary | null;
  isOpen: boolean;
  onClose: () => void;
}

const Detail = ({
  icon: Icon,
  label,
  value,
}: {
  icon: typeof Music;
  label: string;
  value: React.ReactNode;
}) => (
  <div className="d-flex align-items-center justify-content-between py-2 border-bottom">
    <span className="d-flex align-items-center gap-2 text-muted small">
      <Icon size={14} />
      {label}
    </span>
    <span className="fw-bold small text-end">
      {value || <span className="text-muted fw-normal">{t('Not provided')}</span>}
    </span>
  </div>
);

/**
 * Full metadata for a catalog track, including why it may be unavailable.
 *
 * Reads TrackSummary — the shape the catalog endpoint returns — rather than the
 * form's own metadata type, since it shows what is stored rather than what is
 * being entered.
 */
export const TrackDetailsModal: React.FC<TrackDetailsModalProps> = ({ track, isOpen, onClose }) => {
  const { genres, languages } = useBootstrap();

  if (!isOpen || !track) return null;

  const genreName = genres.find((g) => g.id === track.genre)?.name;
  const languageName = languages.find((l) => l.code === track.language)?.name ?? track.language;
  const duration =
    track.duration_minute || track.duration_second
      ? `${track.duration_minute}:${String(track.duration_second).padStart(2, '0')}`
      : '';

  return (
    <div className="modal d-block bg-dark bg-opacity-50" tabIndex={-1} onClick={onClose}>
      <div className="modal-dialog modal-dialog-centered" onClick={(e) => e.stopPropagation()}>
        <div className="modal-content shadow-lg border-0 rounded-4 p-4">
          <button onClick={onClose} className="btn-close position-absolute top-0 end-0 m-3" aria-label={t('Close')} />

          <div className="d-flex align-items-center gap-3 border-bottom pb-3 mb-3">
            <div
              className="rounded-3 bg-light d-flex align-items-center justify-content-center flex-shrink-0"
              style={{ width: '56px', height: '56px' }}
            >
              <Music size={24} className="text-secondary" />
            </div>
            <div className="pe-4">
              <h5 className="fw-bold mb-0">{track.title}</h5>
              <p className="text-muted small mb-0">{track.performer}</p>
            </div>
          </div>

          <Detail icon={Clock} label={t('Duration')} value={duration} />
          <Detail icon={Tag} label={t('Genre')} value={genreName} />
          <Detail icon={Tag} label={t('Language')} value={languageName} />
          <Detail icon={Code} label="ISRC" value={track.isrc} />
          <Detail icon={Code} label="ISWC" value={track.iswc} />

          <div className="mt-3">
            {track.isInContract ? (
              <div className="alert alert-warning d-flex align-items-start gap-2 py-2 mb-0 small">
                <Lock size={16} className="flex-shrink-0 mt-1" />
                <span>
                  <strong className="d-block">{t('Already under contract')}</strong>
                  {track.contractDetails ?? t('This track is covered by an active publishing contract.')}
                </span>
              </div>
            ) : track.splitSheet?.locked ? (
              <div className="alert alert-secondary d-flex align-items-start gap-2 py-2 mb-0 small">
                <Lock size={16} className="flex-shrink-0 mt-1" />
                <span>
                  <strong className="d-block">{t('Split sheet locked')}</strong>
                  {track.splitSheet.reason ?? t('Another request is currently holding this split sheet.')}
                </span>
              </div>
            ) : track.splitSheet?.state === 'established' ? (
              <div className="alert alert-success d-flex align-items-start gap-2 py-2 mb-0 small">
                <FileSpreadsheet size={16} className="flex-shrink-0 mt-1" />
                <span>
                  <strong className="d-block">{t('Established split sheet')}</strong>
                  {t('The split is already agreed, so no new signing round is needed.')}
                </span>
              </div>
            ) : (
              <div className="alert alert-info d-flex align-items-start gap-2 py-2 mb-0 small">
                <CheckCircle2 size={16} className="flex-shrink-0 mt-1" />
                <span>{t('Available — the split will be declared as part of this request.')}</span>
              </div>
            )}
          </div>
        </div>
      </div>
    </div>
  );
};
