import React from 'react';
import { ChevronDown, ChevronUp, Plus, X } from 'lucide-react';
import type { RoleEntry } from '../types/release';
import type { Option } from '../../shared/types/common';
import { Input, Select } from '../../shared/components/ui';
import { generateId } from '../utils';
import { t } from '../../shared/lib/i18n';
import { SectionHead } from '../../shared/components/SectionHead';

/** Swap item at `index` with its neighbour in direction `dir`; no-op at the ends. */
function moveItem<T>(list: T[], index: number, dir: -1 | 1): T[] {
  const target = index + dir;
  if (target < 0 || target >= list.length) return list;
  const next = [...list];
  [next[index], next[target]] = [next[target], next[index]];
  return next;
}

/**
 * Contributors and productions. Roles are System\Contributor / System\Production
 * ids, so the select carries integers and shows "(Legacy)" for retired options.
 */
export const ContributorManager = ({
  entries,
  onChange,
  title,
  emptyText,
  roles,
  icon = 'group',
}: {
  entries: RoleEntry[];
  onChange: (entries: RoleEntry[]) => void;
  title: string;
  /** Whole translated sentence shown when there are no entries. */
  emptyText: string;
  roles: Option[];
  icon?: string;
}) => {
  const update = (id: string, patch: Partial<RoleEntry>) =>
    onChange(entries.map((c) => (c.id === id ? { ...c, ...patch } : c)));

  return (
    <div className="sf-sec bg-light border rounded p-4 shadow-sm mb-4">
      <div className="d-flex align-items-center justify-content-between mb-3">
        <SectionHead icon={icon} title={title} />
        <button
          type="button"
          onClick={() => onChange([...entries, { id: generateId(), name: '', role: null }])}
          className="btn btn-primary sf-add btn-sm d-flex align-items-center gap-1 rounded-pill fw-bold"
          style={{ fontSize: '12px' }}
        >
          <Plus size={14} /> {t('Add')}
        </button>
      </div>

      {entries.length === 0 ? (
        <p className="small text-muted fst-italic mb-0">{emptyText}</p>
      ) : (
        <div className="d-flex flex-column gap-3">
          {entries.map((entry, index) => (
            <div key={entry.id} className="position-relative bg-primary-subtle border rounded p-3 shadow-sm">
              <div className="position-absolute top-0 end-0 mt-2 me-2 d-flex align-items-center gap-1">
                <button
                  type="button"
                  onClick={() => onChange(moveItem(entries, index, -1))}
                  disabled={index === 0}
                  className="btn btn-link text-secondary p-0"
                  aria-label={t('Move up')}
                >
                  <ChevronUp size={16} />
                </button>
                <button
                  type="button"
                  onClick={() => onChange(moveItem(entries, index, 1))}
                  disabled={index === entries.length - 1}
                  className="btn btn-link text-secondary p-0"
                  aria-label={t('Move down')}
                >
                  <ChevronDown size={16} />
                </button>
                <button
                  type="button"
                  onClick={() => onChange(entries.filter((c) => c.id !== entry.id))}
                  className="btn btn-link text-secondary p-0"
                  aria-label={t('Remove')}
                >
                  <X size={16} />
                </button>
              </div>

              <div className="row g-3 pe-4">
                <div className="col-12 col-md-6">
                  <label className="form-label text-muted fw-bold text-uppercase" style={{ fontSize: '10px' }}>
                    {t('Name')} <span className="text-danger">*</span>
                  </label>
                  <Input
                    value={entry.name}
                    onChange={(e) => update(entry.id, { name: e.target.value })}
                    placeholder={t('e.g. John Doe')}
                    className="form-control-sm"
                  />
                </div>
                <div className="col-12 col-md-6">
                  <label className="form-label text-muted fw-bold text-uppercase" style={{ fontSize: '10px' }}>
                    {t('Role')} <span className="text-danger">*</span>
                  </label>
                  <Select
                    value={entry.role ?? ''}
                    onChange={(e) => update(entry.id, { role: e.target.value ? Number(e.target.value) : null })}
                    className="form-select-sm"
                  >
                    <option value="">{t('Select Role')}</option>
                    {roles.map((r) => (
                      <option key={r.id} value={r.id}>
                        {r.legacy ? t(':name (Legacy)', { name: r.name }) : r.name}
                      </option>
                    ))}
                  </Select>
                </div>
              </div>
            </div>
          ))}
        </div>
      )}
    </div>
  );
};
