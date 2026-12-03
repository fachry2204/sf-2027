import React from 'react';
import { FileSpreadsheet } from 'lucide-react';
import { totalShare } from './SongwriterManager';
import type { Songwriter } from '../types/common';
import { t } from '../lib/i18n';

/** Segment colours, cycled. Distinct hues so adjacent slices stay readable. */
const SEGMENT_COLORS = ['bg-primary', 'bg-success', 'bg-info', 'bg-warning', 'bg-secondary'];

export interface SplitSheetBreakdownProps {
  /** A sheet's members, or any roster — Step 3 passes the roster being submitted. */
  members: Songwriter[];
  /** The sheet's internal number, shown next to the heading when there is one. */
  reference?: string | null;
  roleLabel?: (role: string) => string;
  emptyMessage?: string;
}

/**
 * Ownership breakdown: a stacked bar plus a legend naming each member, their role
 * and their share.
 *
 * This is the reason to pick an established sheet at all — it shows at a glance
 * that the split is settled and who holds what, before committing to it.
 */
export const SplitSheetBreakdown: React.FC<SplitSheetBreakdownProps> = ({
  members,
  reference = null,
  roleLabel,
  emptyMessage = t('This sheet has no members recorded.'),
}) => {
  const total = totalShare(members);

  if (members.length === 0) {
    return <p className="text-muted small mb-0">{emptyMessage}</p>;
  }

  // Rows made in the browser carry no id (only saved sheet members do), so the
  // position is the fallback key.
  const keyOf = (member: Songwriter, index: number) => member.id ?? `row-${index}`;

  return (
    <div className="d-flex flex-column gap-3 mt-2">
      <div className="d-flex align-items-center justify-content-between small fw-semibold">
        <span className="d-flex align-items-center gap-2 fw-bold">
          <FileSpreadsheet size={16} className="text-primary" />
          {t('Share Ownership Split')}
          {reference && <span className="text-muted font-monospace">({reference})</span>}
        </span>
        <span
          className={`badge font-monospace ${
            Math.abs(total - 100) < 0.01
              ? 'bg-primary-subtle text-primary-emphasis'
              : 'bg-danger-subtle text-danger-emphasis'
          }`}
        >
          {t(':total% Total Share', { total: Number(total.toFixed(2)) })}
        </span>
      </div>

      <div className="progress" style={{ height: '16px' }}>
        {members.map((member, index) => (
          <div
            key={keyOf(member, index)}
            style={{ width: `${member.share}%` }}
            className={`progress-bar ${SEGMENT_COLORS[index % SEGMENT_COLORS.length]}`}
            title={`${member.name} (${member.role}): ${member.share}%`}
          />
        ))}
      </div>

      <div className="d-flex flex-wrap align-items-center gap-3 pt-1 small">
        {members.map((member, index) => (
          <div key={keyOf(member, index)} className="d-flex align-items-center gap-1">
            <span
              className={`badge rounded-circle ${SEGMENT_COLORS[index % SEGMENT_COLORS.length]} p-1`}
              style={{ width: '10px', height: '10px' }}
            />
            <span className="fw-bold">{member.name}</span>
            <span className="text-muted">({roleLabel ? roleLabel(member.role) : member.role}):</span>
            <span className="fw-bold text-primary font-monospace">
              {Number((member.share || 0).toFixed(2))}%
            </span>
          </div>
        ))}
      </div>
    </div>
  );
};
