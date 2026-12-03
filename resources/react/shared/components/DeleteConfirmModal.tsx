import React, { useEffect, useState } from 'react';
import { AlertTriangle } from 'lucide-react';
import { t } from '../lib/i18n';

export interface DeletePreviewLine {
  /** What will be destroyed, or kept. Kept lines matter as much as destroyed ones. */
  text: string;
  tone: 'destroy' | 'keep';
}

interface Props {
  open: boolean;
  /** Record title, retyped by the user to arm the button. */
  title: string;
  /** Resolved when the modal opens; null while loading. */
  lines: DeletePreviewLine[] | null;
  busy?: boolean;
  onCancel: () => void;
  onConfirm: () => void;
}

/**
 * Confirmation for an irreversible delete.
 *
 * Deletion is a hard delete at any status: signing rounds, signatures, tracks
 * and files all go, and there is no undo. Retyping the title is deliberate
 * friction — it is the only safety net between a misclick and a destroyed
 * record.
 *
 * The "kept" lines exist because the most misunderstood part of this feature is
 * that an established split sheet SURVIVES the delete. Saying so here is
 * cheaper than explaining it afterwards.
 */
export const DeleteConfirmModal = ({ open, title, lines, busy = false, onCancel, onConfirm }: Props) => {
  const [typed, setTyped] = useState('');

  useEffect(() => {
    if (open) setTyped('');
  }, [open]);

  if (!open) return null;

  const armed = typed.trim() === title.trim() && !busy && lines !== null;

  return (
    <>
      <div className="modal-backdrop fade show" style={{ zIndex: 1050 }} />
      <div className="modal fade show d-block" tabIndex={-1} style={{ zIndex: 1055 }} role="dialog">
        <div className="modal-dialog modal-dialog-centered">
          <div className="modal-content">
            <div className="modal-header">
              <h5 className="modal-title d-flex align-items-center gap-2">
                <AlertTriangle size={18} className="text-danger" />
                {t('Delete permanently')}
              </h5>
              <button type="button" className="btn-close" onClick={onCancel} disabled={busy} />
            </div>

            <div className="modal-body">
              {lines === null ? (
                <p className="text-muted mb-0">{t('Checking what this would remove…')}</p>
              ) : (
                <>
                  <p>{t('This cannot be undone.')}</p>
                  <ul className="list-unstyled small mb-3">
                    {lines.map((line, i) => (
                      <li key={i} className={line.tone === 'destroy' ? 'text-danger' : 'text-success'}>
                        {line.tone === 'destroy' ? '✗' : '✓'} {line.text}
                      </li>
                    ))}
                  </ul>
                </>
              )}

              <label className="form-label small">
                {/* i18n: split around <strong> */}
                {t('Type|verb')} <strong>{title}</strong> {t('to confirm')}
              </label>
              <input
                className="form-control"
                value={typed}
                onChange={(e) => setTyped(e.target.value)}
                disabled={busy || lines === null}
              />
            </div>

            <div className="modal-footer">
              <button type="button" className="btn btn-outline-secondary" onClick={onCancel} disabled={busy}>
                {t('Cancel')}
              </button>
              <button type="button" className="btn btn-danger" onClick={onConfirm} disabled={!armed}>
                {busy ? t('Deleting…') : t('Delete permanently')}
              </button>
            </div>
          </div>
        </div>
      </div>
    </>
  );
};
