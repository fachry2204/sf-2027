import React from 'react';
import { FileAudio } from 'lucide-react';
import { sfIcon } from '../../shared/components/SfIcon';
import { FileDropzone, FormGroup } from '../../shared/components/ui';
import { useTrackUpload } from '../../shared/hooks/useTrackUpload';
import { toFileValue, revokeFileUrl } from '../../shared/lib/fileValue';
import type { FileValue } from '../../shared/types/common';
import type { Track } from '../types/release';
import { AudioCard, FormatNote, assetLabel } from './AssetCards';
import { t } from '../../shared/lib/i18n';

export interface TrackTrimmedAudioUploadProps {
  track: Track;
  onChange: (updates: Partial<Track>) => void;
  error?: string;
  /** Wizard asset step: file card and format note. */
  rich?: boolean;
}

export const TrackTrimmedAudioUpload: React.FC<TrackTrimmedAudioUploadProps> = ({ track, onChange, error, rich }) => {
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
    <FormGroup label={rich ? assetLabel('audio', t('TikTok / Short-Form Reference')) : t('TikTok / Short-Form Reference')} required error={error} classes='d-flex flex-column'>
      <div className="d-flex flex-column gap-2">
        <FileDropzone
          label={t('Upload Short-Form Reference')}
          accept=".wav,.flac"
          icon={sfIcon('audio')}
          value={track.trimmedAudio}
          disabled={upload.uploading}
          helpText={rich ? undefined : t('Choose a WAV or FLAC clip (max 59 seconds).')}
          onChange={handleSelect}
          renderFilled={rich ? ({ remove }) => (
            <AudioCard value={track.trimmedAudio} ready={t('Short-form reference is ready to use')} busy={upload.uploading} remove={remove} />
          ) : undefined}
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

        {!rich && track.trimmedAudio.temp && !upload.uploading && (
          <div className="d-flex align-items-center gap-2 text-success small">
            <FileAudio size={16} />
            <span>{track.trimmedAudio.name}</span>
          </div>
        )}

        {upload.error && <div className="text-danger small">{upload.error}</div>}
        {rich && <FormatNote>{t('WAV or FLAC, maximum 59 seconds.')}</FormatNote>}
      </div>
    </FormGroup>
  );
};
