import React from 'react';
import { FileAudio, Music } from 'lucide-react';
import { FileDropzone, FormGroup } from '../../shared/components/ui';
import { useTrackUpload } from '../../shared/hooks/useTrackUpload';
import { toFileValue, revokeFileUrl } from '../../shared/lib/fileValue';
import type { FileValue } from '../../shared/types/common';
import type { Track } from '../types/release';
import { t } from '../../shared/lib/i18n';

export interface TrackFullAudioUploadProps {
  track: Track;
  onChange: (updates: Partial<Track>) => void;
  error?: string;
}

const formatDuration = (seconds: number) =>
  `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;

export const TrackFullAudioUpload: React.FC<TrackFullAudioUploadProps> = ({ track, onChange, error }) => {
  const upload = useTrackUpload();

  const clear = () => {
    revokeFileUrl(track.fullAudio.url);
    onChange({ duration: 0, fullAudio: { file: null, name: '', size: 0, url: '', temp: '', duration: 0 } });
  };

  const handleSelect = async (v: FileValue) => {
    const file = v.file;
    if (!file) {
      clear();
      return;
    }

    const result = await upload.upload(file, 'full');
    if (!result) {
      clear();
      return;
    }

    revokeFileUrl(track.fullAudio.url);
    onChange({ duration: result.duration, fullAudio: { ...toFileValue(file), temp: result.tempName, duration: result.duration } });
  };

  return (
    <FormGroup label={t('Full Song Audio')} required error={error} classes='d-flex flex-column'>
      <div className="d-flex flex-column gap-2">
        <FileDropzone
          label={t('Upload Full Song Audio')}
          accept=".wav,.flac"
          icon={Music}
          value={track.fullAudio}
          disabled={upload.uploading}
          helpText={t('Choose a WAV or FLAC master file.')}
          onChange={handleSelect}
          slot={track.fullAudio.url && <audio controls src={track.fullAudio.url} />}
        />

        {upload.uploading && (
          <div>
            <div className="progress" style={{ height: '6px' }}>
              <div
                className="progress-bar progress-bar-striped progress-bar-animated"
                style={{ width: `${Math.round(upload.progress * 100)}%` }}
              />
            </div>
            <small className="text-muted">{t('Uploading… :percent%', { percent: Math.round(upload.progress * 100) })}</small>
          </div>
        )}

        {!upload.uploading && track.fullAudio.duration > 0 && (
          <div className="d-flex align-items-center gap-2 text-success small">
            <FileAudio size={16} />
            <span>
              {track.fullAudio.name}
              {track.fullAudio.name ? ' · ' : ''}
              {formatDuration(track.fullAudio.duration)}
            </span>
          </div>
        )}

        {upload.error && <div className="text-danger small">{upload.error}</div>}
      </div>
    </FormGroup>
  );
};
