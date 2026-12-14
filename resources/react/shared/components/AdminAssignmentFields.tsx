import React, { useState } from 'react';
import { TriangleAlert } from 'lucide-react';
import { SearchablePicker } from './SearchablePicker';
import { FormGroup, Select } from './ui';
import { useProfileOptions } from '../hooks/useProfileOptions';
import { useBootstrap } from '../context/BootstrapContext';
import type { ProfileOption } from '../types/common';
import { t } from '../lib/i18n';

interface Props {
  /** Selected owner. */
  profileId: number | null;
  /** Must clear everything scoped to the previous customer — see the dialog below. */
  onProfileChange: (id: number) => void;
  /**
   * True when the form already holds material belonging to the current customer
   * (a picked track, release or split sheet). Only then is reassigning
   * destructive enough to be worth interrupting.
   */
  hasCustomerData?: boolean;
  /**
   * How many requests share the recording this one links to. Above one, editing
   * the recording details corrects it for all of them — worth saying so, since
   * nothing on the form otherwise suggests the data is shared.
   */
  sharedRecordingCount?: number;
  /** Current status value, and the whitelist the server will accept. */
  status: string;
  statuses: readonly string[];
  onStatusChange: (status: string) => void;
  fieldError: (key: string) => string | undefined;
  /**
   * Edit mode. The owner is fixed once the record exists — it decides which
   * material is reachable and which roster is valid — so it is shown rather than
   * hidden, and cannot be changed.
   */
  ownerLocked?: boolean;
  /** Releases only: where the release is distributed. */
  aggregator?: string;
  onAggregatorChange?: (aggregator: string) => void;
}

const LABELS: Record<string, string> = {
  draft: 'Draft',
  pending: 'Pending',
  review: 'Under review',
  uploading: 'Uploading',
  released: 'Released',
  rejected: 'Rejected',
  revision: 'Revision',
  completed: 'Completed',
};

/**
 * The two controls only staff see: who the record belongs to, and a direct
 * status write.
 *
 * Rendered by the wizards under capabilities.canSelectProfile / canSetStatus,
 * which come from the server — not from the DOM. Both wizards use this, so the
 * warning text about side effects is stated once.
 */
export const AdminAssignmentFields = ({
  profileId,
  onProfileChange,
  hasCustomerData = false,
  sharedRecordingCount = 0,
  status,
  statuses,
  onStatusChange,
  fieldError,
  ownerLocked = false,
  aggregator = '',
  onAggregatorChange,
}: Props) => {
  const { capabilities, profiles: seed, aggregators = [] } = useBootstrap();
  const { profiles, loading, search } = useProfileOptions(seed, profileId);
  const [pending, setPending] = useState<ProfileOption | null>(null);

  if (!capabilities.canSelectProfile && !capabilities.canSetStatus) return null;

  const selected = profiles.find((p) => p.id === profileId) ?? null;

  /**
   * A track, release or split sheet belongs to the customer it was picked from,
   * so reassigning has to discard them — otherwise the form would build B's
   * record out of A's material. The server refuses that (guardOwnership), but
   * only on save, once the whole form has been filled in.
   */
  const requestProfile = (p: ProfileOption) => {
    if (p.id === profileId) return;
    if (profileId !== null && hasCustomerData) {
      setPending(p);
      return;
    }
    onProfileChange(p.id);
  };

  const confirmProfile = () => {
    if (pending) onProfileChange(pending.id);
    setPending(null);
  };

  return (
    <div className="card">
      <div className='card-body'>
        <h6 className="fw-bold text-uppercase mb-3 sf-wz-bar">
          {t('Admin only')}
        </h6>

        {sharedRecordingCount > 1 && (
          <div className="alert alert-warning py-2 px-3 small mb-3" role="alert">
            {/* i18n: split around <strong> */}
            {t('This recording is used by')}{' '}
            <strong>{t(':count requests', { count: sharedRecordingCount })}</strong>.{' '}
            {t('Corrections to its details apply to all of them.')}
          </div>
        )}

        <div className='row'>
          {capabilities.canSelectProfile && (
            <div className='col-md-6'>
              <FormGroup
                label={t('Assign to user')}
                required
                error={fieldError('profileid')}
                helpText={t('The customer this record belongs to.')}
              >
                {ownerLocked ? (
                  <>
                    <input className="form-control" value={selected?.name ?? '—'} readOnly disabled />
                    <div className="form-text">
                      {t('Set when the request was created and cannot be changed.')}
                    </div>
                  </>
                ) : (
                  <SearchablePicker
                    items={profiles}
                    loading={loading}
                    getKey={(p) => p.id}
                    getLabel={(p) => p.name}
                    value={selected}
                    onSelect={requestProfile}
                    onSearchChange={search}
                    placeholder={t('Select a user…')}
                    searchPlaceholder={t('Search by name…')}
                    emptyMessage={t('No users match your search.')}
                    renderOption={(p) => <span>{p.name}</span>}
                  />
                )}
              </FormGroup>
            </div>
          )}

          {capabilities.canSetStatus && (
            <div className='col-md-6'>
              <FormGroup
                label={t('Status')}
                error={fieldError('status')}
                helpText={t('Sets the status directly. This does not run the usual steps — no notifications are sent and no split sheet is established.')}
              >
                <Select value={status} onChange={(e) => onStatusChange(e.target.value)}>
                  {!statuses.includes(status) && (
                    <option value={status} disabled>
                      {LABELS[status] ?? status}
                    </option>
                  )}
                  {statuses.map((s) => (
                    <option key={s} value={s}>
                      {LABELS[s] ?? s}
                    </option>
                  ))}
                </Select>
              </FormGroup>
            </div>
          )}

          {onAggregatorChange && aggregators.length > 0 && (
            <div className='col-md-6'>
              <FormGroup label={t('Aggregator')} error={fieldError('aggregator')}>
                <Select value={aggregator} onChange={(e) => onAggregatorChange(e.target.value)}>
                  <option value="">{t('-- Unassigned --')}</option>
                  {aggregator && !aggregators.includes(aggregator) && <option value={aggregator}>{aggregator}</option>}
                  {aggregators.map((name) => (
                    <option key={name} value={name}>{name}</option>
                  ))}
                </Select>
              </FormGroup>
            </div>
          )}
        </div>

      </div>

      {pending && (
        <div className="modal d-block bg-dark bg-opacity-50" tabIndex={-1} onClick={() => setPending(null)}>
          <div className="modal-dialog modal-dialog-centered" onClick={(e) => e.stopPropagation()}>
            <div className="modal-content shadow-lg border-0 rounded-4 p-4">
              <div className="d-flex align-items-start gap-3 mb-3">
                <TriangleAlert size={24} className="text-warning flex-shrink-0" />
                <div>
                  <h5 className="fw-bold mb-1">{t('Assign to :name?', { name: pending.name })}</h5>
                  <p className="text-muted small mb-0">
                    {selected
                      ? t('This clears the form. The track, release and split sheet chosen so far belong to :name and cannot be carried over to another account.', { name: selected.name })
                      : t('This clears the form. The track, release and split sheet chosen so far belong to the current user and cannot be carried over to another account.')}
                  </p>
                </div>
              </div>
              <div className="d-flex justify-content-end gap-2">
                <button type="button" className="btn btn-outline-secondary btn-sm" onClick={() => setPending(null)}>
                  {t('Cancel')}
                </button>
                <button type="button" className="btn btn-warning btn-sm fw-bold" onClick={confirmProfile}>
                  {t('Reassign and clear')}
                </button>
              </div>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};
