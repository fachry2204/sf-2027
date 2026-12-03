import React from 'react';
import { ChevronDown, ChevronUp, Trash2 } from 'lucide-react';
import type { RoleOption, Songwriter, SongwriterRole } from '../types/common';
import { t } from '../lib/i18n';

type SongwriterKey = 'name' | 'share' | 'role' | 'email' | 'publisher' | 'lmk' | 'ktp_num' | 'phone';

export interface SongwriterField {
  key: SongwriterKey;
  label: string;
  placeholder: string;
  isRequired: boolean;
}

export interface SongwriterRowProps {
  songwriter: Songwriter;
  index: number;
  isOwner: boolean;
  isAccountHolder?: boolean;

  // The request owner's publisher is fixed to Soundfresh.
  lockPublisher?: boolean;

  // Determine if the songwriter fields are partially required, used in release
  isPartialRequired: boolean;

  roleOptions: RoleOption[];
  onUpdate: (patch: Partial<Songwriter>) => void;
  onRemove: () => void;
  onMoveUp?: () => void;
  onMoveDown?: () => void;
  errorFor: (field: SongwriterKey) => string | undefined;
  canMoveUp?: boolean;
  canMoveDown?: boolean;
}

export const SongwriterRow: React.FC<SongwriterRowProps> = ({
  songwriter,
  index,
  isOwner,
  isPartialRequired,
  isAccountHolder,
  lockPublisher = false,
  roleOptions,
  onUpdate,
  onRemove,
  onMoveUp,
  onMoveDown,
  canMoveUp,
  canMoveDown,
  errorFor,
}) => {

  const fields: SongwriterField[] = [
    {
      key: 'publisher',
      label: t('Publisher'),
      placeholder: t('Publisher name'),
      isRequired: !isPartialRequired,
    },
    {
      key: 'lmk',
      label: t('PRO / Society (LMK)'),
      placeholder: t('e.g. WAMI, ASCAP, BMI'),
      isRequired: false,
    },
    {
      key: 'phone',
      label: t('Phone Number'),
      placeholder: '+62 812-3456-7890',
      isRequired: !isPartialRequired,
    },
  ];

  return (
    <div className="border rounded shadow-sm overflow-hidden bg-light">

      {/* Header */}
      <div className="bg-primary-subtle px-3 py-2 border-bottom d-flex flex-wrap gap-3 align-items-center justify-content-between">
        <div className="d-flex align-items-center gap-2">
          <span
            className="badge bg-primary text-dark rounded-circle d-flex align-items-center justify-content-center"
            style={{ width: '24px', height: '24px' }}
          >
            {index + 1}
          </span>
          <span className="fw-bold">{songwriter.name || t('Songwriter #:number', { number: index + 1 })}</span>
          {isOwner && <span className="badge bg-dark text-white">{t('You')}</span>}
          {!isOwner && isAccountHolder && (
            <span className="badge bg-secondary text-white" title={t('This member is the account holder')}>{t('Account holder')}</span>
          )}
        </div>

        <div className="d-flex align-items-center gap-2">
          <div
            className="d-flex align-items-center border border-primary rounded overflow-hidden"
          >
            <label className="px-2 py-1 text-primary-emphasis fw-bold text-uppercase" style={{ fontSize: '10px' }}>
              {t('Share')} <span className="text-danger">*</span>
            </label>
            <input
              type="number"
              min="0"
              max="100"
              step="0.01"
              value={songwriter.share || ''}
              onChange={(e) => onUpdate({ share: parseFloat(e.target.value) || 0 })}
              className={`form-control form-control-sm border-0 border-start border-primary text-center fw-bold ${errorFor('share') ? 'is-invalid' : ''
                }`}
              style={{ width: '72px', borderRadius: 0, boxShadow: 'none' }}
            />
            <span className="px-2 fw-bold text-primary-emphasis">%</span>
          </div>

          {onMoveUp && (
            <button
              type="button"
              onClick={onMoveUp}
              disabled={!canMoveUp}
              className="btn btn-outline-secondary btn-sm p-1 d-flex align-items-center justify-content-center border-0"
              title={t('Move songwriter up')}
            >
              <ChevronUp size={16} />
            </button>
          )}
          {onMoveDown && (
            <button
              type="button"
              onClick={onMoveDown}
              disabled={!canMoveDown}
              className="btn btn-outline-secondary btn-sm p-1 d-flex align-items-center justify-content-center border-0"
              title={t('Move songwriter down')}
            >
              <ChevronDown size={16} />
            </button>
          )}

          {!isOwner && (
            <button
              type="button"
              onClick={onRemove}
              className="btn btn-outline-danger btn-sm p-1 d-flex align-items-center justify-content-center border-0"
              title={t('Remove songwriter')}
            >
              <Trash2 size={16} />
            </button>
          )}
        </div>
      </div>

      {/* Form content */}
      <div className="p-4 row g-3">

        {/* Name */}
        <div className="col-12 col-md-6 col-lg-4">
          <label className="form-label text-muted fw-bold text-uppercase" style={{ fontSize: '10px' }}>
            {t('Full Legal Name')} <span className="text-danger">*</span>
          </label>
          <input
            type="text"
            className={`form-control form-control-sm ${errorFor('name') ? 'is-invalid' : ''}`}
            placeholder={t('Legal name')}
            value={songwriter.name}
            disabled={isOwner}
            onChange={(e) => onUpdate({ name: e.target.value })}
          />
          {errorFor('name') && <div className="invalid-feedback d-block">{errorFor('name')}</div>}
        </div>

        {/* Role */}
        <div className="col-12 col-md-6 col-lg-4">
          <label className="form-label text-muted fw-bold text-uppercase" style={{ fontSize: '10px' }}>
            {t('Role')} <span className="text-danger">*</span>
          </label>
          <select
            className={`form-select form-select-sm ${errorFor('role') ? 'is-invalid' : ''}`}
            value={songwriter.role}
            onChange={(e) => onUpdate({ role: e.target.value as SongwriterRole })}
          >
            {roleOptions.length === 0 && <option value={songwriter.role}>{songwriter.role}</option>}
            {roleOptions.map((r) => (
              <option key={r.id} id={r.id} value={r.id}>
                {r.name}
              </option>
            ))}
          </select>
          {errorFor('role') && <div className="invalid-feedback d-block">{errorFor('role')}</div>}
        </div>

        {/* Email */}
        <div className="col-12 col-md-6 col-lg-4">
          <label className="form-label text-muted fw-bold text-uppercase" style={{ fontSize: '10px' }}>
            {t('Email')} <span className="text-danger">*</span>
          </label>
          <input
            type="text"
            className={`form-control form-control-sm ${errorFor('email') ? 'is-invalid' : ''}`}
            placeholder={t('Email Address')}
            value={songwriter.email}
            disabled={isOwner}
            onChange={(e) => onUpdate({ email: e.target.value })}
          />
          {errorFor('email') && <div className="invalid-feedback d-block">{errorFor('email')}</div>}
        </div>

        {fields.map((field) => {
          return (
            <div key={field.key} className="col-12 col-md-6 col-lg-4">
              <label className="form-label text-muted fw-bold text-uppercase" style={{ fontSize: '10px' }}>
                {field.label} {field.isRequired && <span className="text-danger">*</span>}
              </label>
              <input
                type={field.key === 'email' ? 'email' : 'text'}
                className={`form-control form-control-sm ${errorFor(field.key) ? 'is-invalid' : ''}`}
                placeholder={field.placeholder}
                value={songwriter[field.key] ?? ''}
                disabled={(isOwner && field.key == 'phone') || (lockPublisher && field.key == 'publisher')}
                onChange={(e) => onUpdate({ [field.key]: e.target.value } as Partial<Songwriter>)}
              />
              {errorFor(field.key) && <div className="invalid-feedback d-block">{errorFor(field.key)}</div>}
            </div>
          );
        })}
      </div >
    </div >
  );
};
