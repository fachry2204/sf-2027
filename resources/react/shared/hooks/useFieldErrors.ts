import { useCallback, useState } from 'react';
import { ApiRequestError, SessionExpiredError } from '../api/client';
import { notify } from '../lib/toast';
import { t } from '../lib/i18n';

export interface FieldErrorState {
  /** Laravel-style keys, e.g. "tracks.0.songwriters" or "songwriters.1.email". */
  errors: Record<string, string[]>;
  message: string | null;
  part: 'release' | 'track' | 'publishing' | null;
  /** Track index when part === 'track'. */
  position: number | null;
}

const EMPTY: FieldErrorState = { errors: {}, message: null, part: null, position: null };

/**
 * Turns an API failure into renderable field errors.
 *
 * A toast alone would say "validation failed" while hiding which of forty fields
 * caused it, so 422s render inline against their inputs and the toast carries
 * only the summary. `part` and `position` let the caller jump the user to the
 * offending step and track.
 */
export function useFieldErrors() {
  const [state, setState] = useState<FieldErrorState>(EMPTY);

  const clear = useCallback(() => setState(EMPTY), []);

  /** Returns true if the caller should treat this as handled. */
  const capture = useCallback((e: unknown): boolean => {
    if (e instanceof SessionExpiredError) {
      setState({ ...EMPTY, message: e.message });
      notify('error', e.message);
      return true;
    }

    if (e instanceof ApiRequestError) {
      setState({
        errors: e.errors,
        message: e.message,
        part: e.part,
        position: e.position,
      });
      notify('error', e.message);
      return true;
    }

    const message = e instanceof Error ? e.message : t('Something went wrong.');
    setState({ ...EMPTY, message });
    notify('error', message);
    return false;
  }, []);

  /** First message for a field, or undefined. */
  const fieldError = useCallback(
    (key: string): string | undefined => state.errors[key]?.[0],
    [state.errors],
  );

  /**
   * Errors for a nested collection, re-keyed relative to it.
   * "songwriters.1.email" becomes "1.email" for SongwriterManager.
   */
  const scopedErrors = useCallback(
    (prefix: string): Record<string, string[]> => {
      const out: Record<string, string[]> = {};
      const full = `${prefix}.`;
      for (const [key, value] of Object.entries(state.errors)) {
        if (key.startsWith(full)) out[key.slice(full.length)] = value;
      }
      return out;
    },
    [state.errors],
  );

  return { ...state, capture, clear, fieldError, scopedErrors };
}
