import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';

import PublishingAdminApp from './publishing/AdminApp.tsx';
import PublishingApp from './publishing/App.tsx';
import ReleaseApp from './release/App.tsx';
import ReleaseAdminApp from './release/AdminApp.tsx';
import ReleaseShow from './release/Show.tsx';
import { prefetchAvailableTracks } from './shared/api/releaseApi';
import './index.css';

const apps = {
  publishing: PublishingApp,
  release: ReleaseApp,
  'release-show': ReleaseShow,
  // Staff get their own component tree, not the customer wizard with branches.
  'publishing-admin': PublishingAdminApp,
  'release-admin': ReleaseAdminApp,
};

/** Mounts that talk to the admin endpoint group. */
const ADMIN_APPS: string[] = ['publishing-admin', 'release-admin'];

const root = document.getElementById('react-root');

if (root) {
  const appName = root.dataset.app as keyof typeof apps;
  const App = apps[appName];

  // Warm the customer existing-track catalog. Admin pages pick tracks for a
  // profile that is not known at boot, so their catalog is fetched lazily by
  // the picker; prefetching here would hit the CustomerVerified-gated customer
  // endpoint and 403 for staff.
  if (!ADMIN_APPS.includes(appName)) {
    prefetchAvailableTracks();
  }

  /**
   * Record id for edit mode. Absent on create.
   *
   * data-app also picks which endpoint GROUP the client calls. Forging
   * "release-admin" in the markup is harmless: every /v2/session/admin/* route
   * is gated by can: middleware, so a non-admin gets 403 and an empty wizard.
   *
   * CAPABILITIES still come only from the server payload — the DOM never decides
   * what a user may do, only which URL is tried.
   */
  const raw = root.dataset.id;
  const recordId = raw && /^\d+$/.test(raw) ? Number(raw) : null;

  if (App) {
    createRoot(root).render(
      <StrictMode>
        <App recordId={recordId} apiScope={ADMIN_APPS.includes(appName) ? 'admin' : 'customer'} />
      </StrictMode>,
    );
  }
}
