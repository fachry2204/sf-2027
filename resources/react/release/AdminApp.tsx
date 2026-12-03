import React from 'react';
import { AdminReleaseForm } from './components/AdminReleaseForm';

/**
 * The staff mount. Separate from App.tsx so the customer wizard stops carrying
 * admin branches — its step gates were written for a customer creating a release
 * and got in the way of staff, who are allowed to change anything.
 */
export default function AdminApp({ recordId = null }: { recordId?: number | null }) {
  return <AdminReleaseForm recordId={recordId} />;
}