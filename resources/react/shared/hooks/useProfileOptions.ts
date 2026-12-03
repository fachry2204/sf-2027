import { useCallback, useEffect, useRef, useState } from 'react';
import { searchProfiles } from '../api/publishingApi';
import type { ProfileOption } from '../types/common';

const DEBOUNCE_MS = 300;

/**
 * Customers for the admin "assign to user" picker.
 *
 * Seeded from the bootstrap payload's first page, then queried server-side as
 * the user types. The list used to be sent whole on every wizard load, which is
 * fine at a hundred customers and painful at thousands — and the search box
 * could not work until all of them had arrived.
 */
export function useProfileOptions(seed: ProfileOption[], selectedId: number | null = null) {
  const [profiles, setProfiles] = useState<ProfileOption[]>(seed);
  const [loading, setLoading] = useState(false);
  const timer = useRef<ReturnType<typeof setTimeout> | null>(null);
  const latest = useRef(0);

  /**
   * The currently selected option, remembered separately.
   *
   * The picker resolves its label by finding the id in `profiles`, so a search
   * that filters the owner out would blank the trigger mid-edit. Holding it here
   * and re-adding it below keeps the selection visible whatever is being typed.
   */
  const selected = useRef<ProfileOption | null>(null);
  const known = [...seed, ...profiles].find((p) => p.id === selectedId) ?? null;
  if (known) selected.current = known;

  // The seed arrives after the bootstrap fetch resolves, not on first render.
  useEffect(() => {
    setProfiles((current) => (current.length === 0 ? seed : current));
  }, [seed]);

  const search = useCallback(
    (query: string) => {
      if (timer.current) clearTimeout(timer.current);

      const q = query.trim();

      if (q === '') {
        setProfiles(seed);
        setLoading(false);
        return;
      }

      setLoading(true);
      timer.current = setTimeout(async () => {
        // Responses can land out of order; only the newest may write.
        const ticket = ++latest.current;
        try {
          const result = await searchProfiles(q);
          if (ticket === latest.current) setProfiles(result.data);
        } finally {
          if (ticket === latest.current) setLoading(false);
        }
      }, DEBOUNCE_MS);
    },
    [seed],
  );

  useEffect(() => () => {
    if (timer.current) clearTimeout(timer.current);
  }, []);

  // Always offer the selected option, even when the current search excludes it.
  const withSelected =
    selected.current && !profiles.some((p) => p.id === selected.current!.id)
      ? [selected.current, ...profiles]
      : profiles;

  return { profiles: withSelected, loading, search };
}
