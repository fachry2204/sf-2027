import { useEffect } from 'react';

/**
 * Warns before leaving with unsaved work.
 *
 * These wizards have no auto-save by design, so a stray refresh or back-button
 * discards everything typed. Deliberately NOT a localStorage draft cache — the
 * form carries KTP numbers, phone numbers and emails, which must not be written
 * to client storage.
 */
export function useUnsavedChanges(
  isDirty: boolean,
  isNavigatingRef: React.RefObject<boolean>
): void {
  useEffect(() => {
    const handler = (e: BeforeUnloadEvent) => {
      if (!isDirty || isNavigatingRef.current) return;

      e.preventDefault();
      e.returnValue = '';
    };

    window.addEventListener('beforeunload', handler);

    return () => {
      window.removeEventListener('beforeunload', handler);
    };
  }, [isDirty, isNavigatingRef]);
}
