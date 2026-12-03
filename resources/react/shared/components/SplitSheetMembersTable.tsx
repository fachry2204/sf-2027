import React from 'react';
import { totalShare } from './SongwriterManager';
import type { Songwriter } from '../types/common';
import { t } from '../lib/i18n';

export interface SplitSheetMembersTableProps {
  members: Songwriter[];
  roleLabel?: (role: string) => string;
}

/**
 * Read-only view of a split sheet's members.
 *
 * Shown when an existing sheet has been loaded: its terms are already agreed, so
 * they are displayed in full rather than made editable. Every column the backend
 * stores is here, because this is the user's last chance to check the sheet is
 * the right one before committing to it.
 */
export const SplitSheetMembersTable: React.FC<SplitSheetMembersTableProps> = ({
  members,
  roleLabel,
}) => {
  if (members.length === 0) {
    return <p className="text-muted small mb-0">{t('This split sheet has no members recorded.')}</p>;
  }

  const total = totalShare(members);

  return (
    <div className="table-responsive rounded border">
      <table className="table table-sm table-striped table-hover m-0 align-middle text-nowrap" style={{ fontSize: '12px' }}>
        <thead className="bg-primary-subtle">
          <tr className="text-uppercase text-secondary font-monospace">
            <th className="p-2">{t('Name')}</th>
            <th className="p-2">{t('Role')}</th>
            <th className="p-2">{t('Publisher')}</th>
            <th className="p-2">{t('PRO / Society')}</th>
            <th className="p-2">{t('Email')}</th>
            <th className="p-2">{t('Phone')}</th>
            <th className="p-2 text-end">{t('Share %')}</th>
          </tr>
        </thead>
        <tbody>
          {members.map((member) => (
            <tr key={member.id}>
              <td className="p-2 fw-bold">{member.name}</td>
              <td className="p-2 fw-semibold text-secondary">
                {roleLabel ? roleLabel(member.role) : member.role}
              </td>
              <td className="p-2 text-muted">{member.publisher || '—'}</td>
              <td className="p-2 text-muted font-monospace">{member.lmk || '—'}</td>
              <td className="p-2 text-muted">{member.email || '—'}</td>
              <td className="p-2 text-muted">{member.phone || '—'}</td>
              <td className="p-2 text-end fw-bold text-primary-emphasis font-monospace">
                {Number((member.share || 0).toFixed(2))}%
              </td>
            </tr>
          ))}
        </tbody>
        <tfoot>
          <tr className="border-top">
            <th colSpan={6} className="p-2 text-end text-uppercase text-secondary">
              {t('Total')}
            </th>
            <th
              className={`p-2 text-end font-monospace ${
                Math.abs(total - 100) < 0.01 ? 'text-success' : 'text-danger'
              }`}
            >
              {Number(total.toFixed(2))}%
            </th>
          </tr>
        </tfoot>
      </table>
    </div>
  );
};
