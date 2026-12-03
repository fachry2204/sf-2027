import React, { useState } from 'react';
import { Check, X } from 'lucide-react';
import { t } from '../../shared/lib/i18n';

export interface ValidationIconProps {
  isValid: boolean;
  /** Shown on hover when invalid. */
  error?: string;
}

/**
 * Inline pass/fail marker with a hover tooltip carrying the reason.
 *
 * Sits beside each field on the review screen so a problem is visible in place,
 * rather than only as a list at the top that the user has to map back onto the
 * form themselves.
 */
export const ValidationIcon: React.FC<ValidationIconProps> = ({ isValid, error }) => {
  const [showTooltip, setShowTooltip] = useState(false);

  return (
    <span
      className="position-relative d-inline-flex align-items-center ms-2"
      onMouseEnter={() => setShowTooltip(true)}
      onMouseLeave={() => setShowTooltip(false)}
    >
      {isValid ? (
        <span
          className="d-inline-flex align-items-center justify-content-center rounded-circle bg-success text-white shadow-sm"
          style={{ width: '18px', height: '18px', flexShrink: 0 }}
        >
          <Check size={12} strokeWidth={4} />
        </span>
      ) : (
        <span
          className="d-inline-flex align-items-center justify-content-center rounded-circle bg-danger text-white shadow-sm"
          style={{ width: '18px', height: '18px', cursor: 'help', flexShrink: 0 }}
          tabIndex={0}
          onFocus={() => setShowTooltip(true)}
          onBlur={() => setShowTooltip(false)}
        >
          <X size={12} strokeWidth={4} />
        </span>
      )}

      {!isValid && showTooltip && (
        <span
          className="position-absolute bottom-100 start-50 translate-middle-x mb-2 bg-danger text-white px-2 py-1 rounded shadow-sm fw-normal text-center"
          style={{
            fontSize: '12px',
            zIndex: 1050,
            whiteSpace: 'nowrap',
            pointerEvents: 'none',
            letterSpacing: 'normal',
          }}
        >
          {error || t('Invalid')}
          <span
            className="position-absolute top-100 start-50 translate-middle-x"
            style={{
              borderWidth: '5px',
              borderStyle: 'solid',
              borderColor: 'var(--bs-danger) transparent transparent transparent',
            }}
          />
        </span>
      )}
    </span>
  );
};
