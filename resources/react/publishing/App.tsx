import React from 'react';
import { PublishingWizard } from './components/publishing/PublishingWizard';

/** The customer mount. Staff have their own tree — see AdminApp.tsx. */
export default function App({ recordId = null }: { recordId?: number | null }) {
  return <PublishingWizard recordId={recordId} />;
}
