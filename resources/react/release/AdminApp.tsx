import React from 'react';
import { AdminReleaseForm } from './components/AdminReleaseForm';
import { ReleaseWizard } from './components/ReleaseWizard';

/**
 * The staff mount. Separate from App.tsx so the customer wizard stops carrying
 * admin branches — its step gates were written for a customer creating a release
 * and got in the way of staff, who are allowed to change anything.
 */
export default function AdminApp({ recordId = null }: { recordId?: number | null }) {
  // New releases are guided step by step; editing stays the flat form, where everything is reachable at once.
  return recordId ? <AdminReleaseForm recordId={recordId} /> : <ReleaseWizard apiScope="admin" />;
}