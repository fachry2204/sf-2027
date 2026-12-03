import React from 'react';
import { FileAudio, Music } from 'lucide-react';
import { FileDropzone, FormGroup } from '../../shared/components/ui';
import { useTrackUpload } from '../../shared/hooks/useTrackUpload';
import { toFileValue, revokeFileUrl } from '../../shared/lib/fileValue';
import type { FileValue } from '../../shared/types/common';
import type { Track } from '../types/release';
import { t } from '../../shared/lib/i18n';

export interface TrackTrimmedAudioUploadProps {
  track: Track;
  onChange: (updates: Partial<Track>) => void;
  error?: string;
}

export const TrackTrimmedAudioUpload: React.FC<TrackTrimmedAudioUploadProps> = ({ track, onChange, error }) => {
  const upload = useTrackUpload();

  const clear = () => {
    revokeFileUrl(track.trimmedAudio.url);
    onChange({ trimmedAudio: { file: null, name: '', size: 0, url: '', temp: '', duration: 0 } });
  };

  const handleSelect = async (v: FileValue) => {
    const file = v.file;
    if (!file) {
      clear();
      return;
    }

    const result = await upload.upload(file, 'trimmed');
    if (!result) {
      clear();
      return;
    }

    revokeFileUrl(track.trimmedAudio.url);
    onChange({ trimmedAudio: { ...toFileValue(file), temp: result.tempName, duration: result.duration } });
  };

  return (
    <FormGroup label={t('TikTok / Short-Form Reference')} required error={error} classes='d-flex flex-column'>
      <div className="d-flex flex-column gap-2">
        <FileDropzone
          label={t('Upload Short-Form Reference')}
          accept=".wav,.flac"
          icon={Music}
          value={track.trimmedAudio}
          disabled={upload.uploading}
          helpText={t('Choose a WAV or FLAC clip (max 60 seconds).')}
          onChange={handleSelect}
          slot={track.trimmedAudio.url && <audio controls src={track.trimmedAudio.url} />}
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

        {track.trimmedAudio.temp && !upload.uploading && (
          <div className="d-flex align-items-center gap-2 text-success small">
            <FileAudio size={16} />
            <span>{track.trimmedAudio.name}</span>
          </div>
        )}

        {upload.error && <div className="text-danger small">{upload.error}</div>}
      </div>
    </FormGroup>
  );
};
