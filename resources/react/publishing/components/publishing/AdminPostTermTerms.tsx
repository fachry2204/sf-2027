import React from 'react';
import type { PublishingFormData } from '../../types/publishing';
import { t } from '../../../shared/lib/i18n';
import { PostTermClause } from './PostTermClause';

export interface AdminPostTermTermsProps {
  formData: PublishingFormData;
  onUpdate: (patch: Partial<PublishingFormData>) => void;
  fieldError: (key: string) => string | undefined;
}

/**
 * The only part of the customer's review step that survives on the admin form.
 *
 * Copied rather than shared: the rest of Step3ReviewSubmit summarises a wizard
 * the admin form does not run, and every field it restated is already on screen
 * above it in a one-page form.
 */
export const AdminPostTermTerms: React.FC<AdminPostTermTermsProps> = ({
  formData, onUpdate, fieldError,
}) => (
  <section className="card">
    <div className='card-body'>
      <h3 className="h6 fw-bold mb-3">{t('Agreement')}</h3>

      <div className="form-check">
        <input
          className={`form-check-input ${fieldError('accept_terms') ? 'is-invalid' : ''}`}
          type="checkbox"
          id="admin-accept-terms"
          checked={formData.acceptTerms}
          onChange={(e) => onUpdate({ acceptTerms: e.target.checked })}
        />
        <label className="form-check-label small" htmlFor="admin-accept-terms">
          <PostTermClause />
          . <span className="text-danger">*</span>
        </label>
        {fieldError('accept_terms') && (
          <div className="invalid-feedback d-block">{fieldError('accept_terms')}</div>
        )}
      </div>
    </div>
  </section>
);
