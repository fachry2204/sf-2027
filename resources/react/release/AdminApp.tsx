import React from 'react';
import { ReleaseWizard } from './components/ReleaseWizard';

/** The staff mount: create and edit share the same wizard, with the Admin Setup step in front. */
export default function AdminApp({ recordId = null }: { recordId?: number | null }) {
  return <ReleaseWizard recordId={recordId} apiScope="admin" />;
}
