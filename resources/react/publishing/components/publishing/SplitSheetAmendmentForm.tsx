import React from 'react';
import { TriangleAlert } from 'lucide-react';
import type { AmendmentPreview, Songwriter, SplitSheetUsage } from '../../../shared/types/common';
import { SongwriterManager } from '../../../shared/components/SongwriterManager';
import { useBootstrap } from '../../../shared/context/BootstrapContext';
import { t } from '../../../shared/lib/i18n';

export interface SplitSheetAmendmentFormProps {
  usage: SplitSheetUsage;
  draft: Songwriter[];
  total: number;
  reason: string;
  saving: boolean;
  error: string | null;
  onMembersChange: (members: Songwriter[]) => void;
  /** Per-row server errors, keyed `${index}.${field}`. */
  scopedErrors?: Record<string, string[]>;
  onReasonChange: (reason: string) => void;
  /** Who this reaches, once checked. Null until the admin asks. */
  preview: AmendmentPreview | null;
  previewing: boolean;
  /** Ask the server who this reaches — step one of saving. */
  onPreview: () => void;
  /** Dismiss the confirmation and go back to editing. */
  onBack: () => void;
  onSubmit: () => void;
  onCancel: () => void;
}

/**
 * Editing the roster of a sheet, for staff.
 *
 * Reuses SongwriterManager unchanged. Every customer-shaped rule in it is gated
 * on requireOwnerFirst — row 0 locking, owner seeding, reorder suppression — so
 * passing false gives exactly the unconstrained editor an amendment needs, and
 * enables drag reordering as a bonus. currentUser is null because the account
 * holder has no special position in a sheet staff are correcting.
 *
 * Pure view: every piece of state lives in useSplitSheetAmendment.
 */
export const SplitSheetAmendmentForm: React.FC<SplitSheetAmendmentFormProps> = ({
  usage, draft, total, reason, saving, error,
  preview, previewing, onPreview, onBack,
  onMembersChange, onReasonChange, onSubmit, onCancel, scopedErrors = {},
}) => {
  const { songwriterRoles } = useBootstrap();

  // Mirrors the server's min:10 so the client never offers a save the server
  // would refuse — and never refuses one it would accept.
  const reasonTooShort = reason.trim().length < 10;

  return (
  <div className="mt-3">
    {usage.count > 1 && (
      <div className="alert alert-warning py-2 small d-flex align-items-start gap-2">
        <TriangleAlert size={16} className="flex-shrink-0 mt-1" />
        <div>
          <strong className="d-block">{t('This sheet prices :count requests.', { count: usage.count })}</strong>
          {t('Amending it changes the split for all of them, not only this one.')}
          {/* The list, not just the count: staff should be able to look at what
              they are about to reprice before they save it. */}
          <ul className="mb-0 mt-2 ps-3">
            {usage.requests.map((r) => (
              <li key={r.id}>
                <a href={`/v2/admin/publishing/${r.id}`} target="_blank" rel="noopener">
                  #{r.id} {r.title || t('(untitled)')}
                </a>
                <span className="text-muted"> — {r.status}</span>
              </li>
            ))}
          </ul>
        </div>
      </div>
    )}

    <div className="d-flex flex-column gap-3">
      <SongwriterManager
        source="publishing"
        songwriters={draft}
        onChange={onMembersChange}
        roleOptions={songwriterRoles}
        requireOwnerFirst={false}
        currentUser={null}
        instrumental={false}
        errors={scopedErrors}
      />

      {/* SongwriterManager states the total in red when it is not 100. Saying so
          again would be noise; saying that it does not BLOCK the save would not. */}
      {Math.abs(total - 100) > 0.001 && (
        <div className="alert alert-warning py-2 small mb-3">
          {t('The shares above do not total 100%. Saving is still allowed.')}
        </div>
      )}

      <div>
        <label className="form-label small fw-semibold" htmlFor="amend-reason">
          {t('Reason')} <span className="text-danger">*</span>
        </label>
        <textarea
          id="amend-reason" className="form-control" rows={2}
          value={reason} onChange={(e) => onReasonChange(e.target.value)}
          placeholder={t('Why is this split being amended? The songwriters will read this.')}
          aria-describedby="amend-reason-help"
        />
        {/* The save button is gated on this, matching the server's min:10. An
            unexplained disabled button is the worst of both: say what it wants. */}
        <div id="amend-reason-help" className={`form-text ${reasonTooShort ? 'text-danger' : ''}`}>
          {reasonTooShort
            ? t('At least 10 characters needed to save — :remaining to go.', { remaining: 10 - reason.trim().length })
            : t('This is the record of why the split changed. It is sent to everyone on the sheet and to anyone you remove from it. It cannot be edited later.')}
        </div>
      </div>

      {error && <div className="alert alert-danger py-2 small">{error}</div>}
    </div>



    {/* Saving is two steps. The first asks who this reaches; the second says
        yes to emailing them. Repeated amendments are not throttled and a
        cosmetic correction still notifies — both accepted — so the control is
        telling the admin, at the moment of the decision, that real people are
        emailed right now and it cannot be taken back. */}
    {preview ? (
      <div className={`alert py-2 small ${preview.state === 'failed' ? 'alert-warning' : 'alert-info'}`}>
        {/* Four states, four answers. A bare "0 people" is true for a sheet
            nobody agreed to, true for a save that changes nothing, and true for
            a check that never completed — and on screen all three read as a
            broken counter. */}
        {preview.state === 'failed' ? (
          <>
            <strong className="d-block">{t('Could not check who this reaches.')}</strong>
            {t('Saving will still email the songwriters on this sheet.')}
          </>
        ) : preview.state === 'not_established' ? (
          <strong className="d-block">
            {t('Nobody will be emailed — this sheet has not been agreed yet.')}
          </strong>
        ) : preview.state === 'unchanged' ? (
          <strong className="d-block">{t('Nothing has changed, so nobody will be emailed.')}</strong>
        ) : (
          <>
            <strong className="d-block">
              {t('Saving now emails :count people immediately. This cannot be undone.',
                { count: preview.songwriters + preview.owners })}
            </strong>
            {t(':songwriters songwriter(s) and :owners request owner(s) will be notified.', {
              songwriters: preview.songwriters, owners: preview.owners,
            })}
            {preview.skipped > 0 && (
              <span className="d-block text-warning-emphasis">
                {t(':count of them have no email on file and cannot be notified.', { count: preview.skipped })}
              </span>
            )}
          </>
        )}

        <div className="d-flex gap-2 mt-2">
          <button type="button" className="btn btn-primary btn-sm" disabled={saving} onClick={onSubmit}>
            {saving ? t('Saving…') : t('Confirm and save')}
          </button>
          <button type="button" className="btn btn-outline-secondary btn-sm" disabled={saving} onClick={onBack}>
            {t('Back')}
          </button>
        </div>
      </div>
    ) : (
      <div className="d-flex gap-2">
        <button type="button" className="btn btn-primary btn-sm"
          disabled={previewing || reasonTooShort} onClick={onPreview}>
          {previewing ? t('Checking…') : t('Save amendment')}
        </button>
        <button type="button" className="btn btn-outline-secondary btn-sm"
          disabled={previewing} onClick={onCancel}>
          {t('Cancel')}
        </button>
      </div>
    )}
  </div>
);
};
