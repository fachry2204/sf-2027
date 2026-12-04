import React, { useState } from 'react';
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
          className="sf-mark is-ok">
          <span aria-hidden="true" style={{ fontSize: 11, fontWeight: 900, lineHeight: 1 }}>✓</span>
        </span>
      ) : (
        <span
          className="sf-mark is-bad"
          style={{ cursor: 'help' }}
          tabIndex={0}
          aria-label={error || t('Invalid')}
          onFocus={() => setShowTooltip(true)}
          onBlur={() => setShowTooltip(false)}
        >
          <span aria-hidden="true" style={{ fontSize: 11, fontWeight: 900, lineHeight: 1 }}>✕</span>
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
