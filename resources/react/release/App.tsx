import React from 'react';
import { ReleaseWizard } from './components/ReleaseWizard';
import type { Scope } from '../shared/types/common';

export default function App({
  recordId = null,
  apiScope = 'customer',
}: {
  recordId?: number | null;
  /** Which endpoint group to call. Capabilities still come from the server. */
  apiScope?: Scope;
}) {
  return <ReleaseWizard recordId={recordId} apiScope={apiScope} />;
}
