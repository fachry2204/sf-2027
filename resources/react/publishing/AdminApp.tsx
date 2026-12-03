import React from 'react';
import { AdminPublishingForm } from './components/publishing/AdminPublishingForm';

/**
 * The staff mount. Separate from App.tsx so the customer wizard stops carrying
 * admin branches — its gates were written for a customer creating a request and
 * got in the way of staff, who are allowed to change anything.
 */
export default function AdminApp({ recordId = null }: { recordId?: number | null }) {
  return <AdminPublishingForm recordId={recordId} />;
}
