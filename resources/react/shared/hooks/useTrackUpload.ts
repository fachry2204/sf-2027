import { useCallback, useState, useSyncExternalStore } from 'react';
import { AudioValidationError, uploadAudioFile, type UploadResult } from '../api/audio';
import { ApiRequestError } from '../api/client';
import { useBootstrap } from '../context/BootstrapContext';
import { notify } from '../lib/toast';
import { t } from '../lib/i18n';

export interface UploadState {
  uploading: boolean;
  /** 0..1 — completed chunks over total. */
  progress: number;
  error: string | null;
}

const IDLE: UploadState = { uploading: false, progress: 0, error: null };

/*
 * Page-wide registry of uploads in flight. Each upload component owns its own
 * state, so the wizard cannot see it otherwise — and saving while a chunked
 * upload is still running sends a track with no audio.
 */
export interface UploadActivity {
  count: number;
  /** 0..1 — mean progress across running uploads. */
  progress: number;
}

const active = new Map<object, number>();
const listeners = new Set<() => void>();
// Replaced only on change, so useSyncExternalStore sees a stable snapshot.
let snapshot: UploadActivity = { count: 0, progress: 0 };

const emit = () => {
  const values = [...active.values()];
  snapshot = {
    count: values.length,
    progress: values.length ? values.reduce((a, b) => a + b, 0) / values.length : 0,
  };
  listeners.forEach((l) => l());
};
const subscribe = (l: () => void) => {
  listeners.add(l);
  return () => listeners.delete(l);
};
const getSnapshot = () => snapshot;

/** Non-hook read, for guards inside callbacks. */
export const uploadsInFlight = () => snapshot.count;

export function useUploadActivity(): UploadActivity {
  return useSyncExternalStore(subscribe, getSnapshot);
}

/** True while any track upload on the page is still running. */
export function useUploadsInFlight(): boolean {
  return useUploadActivity().count > 0;
}

/**
 * Chunked audio upload with progress.
 *
 * On failure the caller must clear the track's name/content/temp fields —
 * a half-uploaded track that still looks complete is worse than no track,
 * because it passes client validation and fails at submit.
 */
export function useTrackUpload() {
  const [state, setState] = useState<UploadState>(IDLE);
  // Server-decided; admin uploads must not hit the CustomerVerified routes.
  const { scope } = useBootstrap();

  const upload = useCallback(
    async (file: File, type: 'full' | 'trimmed'): Promise<UploadResult | null> => {
      setState({ uploading: true, progress: 0, error: null });
      const key = {};
      active.set(key, 0);
      emit();

      try {
        const result = await uploadAudioFile(file, {
          type,
          scope,
          onProgress: (progress) => {
            setState((s) => ({ ...s, progress }));
            active.set(key, progress);
            emit();
          },
        });
        setState({ uploading: false, progress: 1, error: null });
        notify('success', t('Track upload finished.'));
        return result;
      } catch (e) {
        // Validation failures are the user's to fix (wrong format, wrong bit
        // depth) and read differently from a transport failure.
        // A dropped send clears the track, so the user's next step is to pick the file again.
        const message =
          e instanceof AudioValidationError
            ? e.message
            : e instanceof ApiRequestError && e.status === 0
              ? t('The audio file could not be sent. Please select it again; if this keeps happening, check your connection.')
            : e instanceof Error
              ? e.message
              : t('Track upload failed.');

        setState({ uploading: false, progress: 0, error: message });
        notify('error', message, {
          title: t('Audio upload failed'),
          file: file.name,
          hint:
            type === 'trimmed'
              ? t('Use a WAV or FLAC file, 16 or 24-bit, at most 59 seconds, then upload it again.')
              : t('Use a WAV or FLAC master file, 16 or 24-bit, then upload it again.'),
        });
        return null;
      } finally {
        active.delete(key);
        emit();
      }
    },
    [scope],
  );

  const reset = useCallback(() => setState(IDLE), []);

  return { ...state, upload, reset };
}
