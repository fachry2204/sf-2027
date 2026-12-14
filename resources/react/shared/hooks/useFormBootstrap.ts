import { useEffect, useState } from 'react';
import {
  fetchGenres,
  fetchLanguages,
  fetchSongwriterRoles,
} from '../api/commonApi';
import { fetchPublishingForm, type PublishingFormResponse } from '../api/publishingApi';
import { fetchReleaseForm, type ReleaseFormResponse } from '../api/releaseApi';
import type { BootstrapValue } from '../context/BootstrapContext';
import { EMPTY_CAPABILITIES, type Scope } from '../types/common';
import { t } from '../lib/i18n';

type App = 'publishing' | 'release';

interface Result<TForm> {
  bootstrap: BootstrapValue;
  form: TForm | null;
}

/**
 * Loads reference data and the form payload together.
 *
 * The two fetches run in parallel — neither depends on the other, and the form
 * endpoint is the slower of the two. Every call degrades on 404 (see
 * withFallback), so the wizard boots against a backend that does not exist yet:
 * empty selects and a banner rather than a blank screen.
 *
 * `currentGenre` is passed through as ?current= so a record holding a retired
 * genre keeps it selectable. See docs/solutions/validation/soft-deprecation.md.
 */
export function useFormBootstrap<TForm extends PublishingFormResponse | ReleaseFormResponse>(
  app: App,
  id: number | null,
  currentGenre?: number | null,
  apiScope: Scope = 'customer',
  profileId?: number | null,
): Result<TForm> {
  const [form, setForm] = useState<TForm | null>(null);
  const [bootstrap, setBootstrap] = useState<BootstrapValue>({
    scope: 'customer',
    capabilities: EMPTY_CAPABILITIES,
    currentUser: null,
    genres: [],
    languages: [],
    songwriterRoles: [],
    requestedTrackIds: [],
    profiles: [],
    loading: true,
    error: null,
  });

  useEffect(() => {
    let cancelled = false;

    (async () => {
      try {
        const formPromise = app === 'publishing'
          ? fetchPublishingForm(id, apiScope, profileId)
          : fetchReleaseForm(id, apiScope);

        const [formResult, genres, languages, songwriterRoles] = await Promise.all([
          formPromise,
          fetchGenres(currentGenre),
          fetchLanguages(),
          fetchSongwriterRoles(),
        ]);

        if (cancelled) return;

        setForm(formResult as TForm);
        setBootstrap({
          scope: formResult.scope,
          capabilities: formResult.capabilities,
          currentUser: formResult.currentUser,
          genres,
          languages,
          songwriterRoles,
          requestedTrackIds: 'requestedTrackIds' in formResult ? formResult.requestedTrackIds : [],
          profiles: formResult.options?.profiles ?? [],
          aggregators: (formResult.options as { aggregators?: string[] } | undefined)?.aggregators ?? [],
          loading: false,
          error: null,
        });
      } catch (e) {
        if (cancelled) return;
        console.log(e)
        setBootstrap((s) => ({
          ...s,
          loading: false,
          error:
            e instanceof Error
              ? e.message
              : t('Could not load form data. Some options may be unavailable.'),
        }));
      }
    })();

    return () => {
      cancelled = true;
    };
    // profileId: in admin scope the releases and requestedTrackIds belong to the
    // chosen customer, so picking a different one has to refetch.
  }, [app, id, currentGenre, apiScope, profileId]);

  return { bootstrap, form };
}
