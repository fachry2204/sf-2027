import React from 'react';
import { Check } from 'lucide-react';
import { t } from '../lib/i18n';

export interface WizardStep {
  n: number;
  title: string;
  hint?: string;
  /** Rendered but not reachable, e.g. a step skipped by an established split. */
  skipped?: boolean;
}

export interface WizardStepperProps {
  steps: WizardStep[];
  currentStep: number;
  onStepClick: (step: number) => void;
}

/** Step indicator shared by both wizards. */
export const WizardStepper: React.FC<WizardStepperProps> = ({ steps, currentStep, onStepClick }) => (
  <div className="sf-wizard-stepper d-flex align-items-center justify-content-between position-relative mx-auto py-3 mb-3">
    {steps.map((step, index) => {
      const done = currentStep > step.n;
      const active = currentStep === step.n;

      return (
        <React.Fragment key={step.n}>
          <button
            type="button"
            onClick={() => !step.skipped && onStepClick(step.n)}
            disabled={step.skipped}
            aria-label={`${index + 1}. ${step.title}`}
            aria-current={active ? 'step' : undefined}
            className="d-flex align-items-center gap-2 border-0 bg-transparent p-0 text-start"
            style={{ cursor: step.skipped ? 'default' : 'pointer', minHeight: '44px' }}
          >
            <span
              className={`rounded-circle d-flex align-items-center justify-content-center fw-bold flex-shrink-0 ${active
                ? 'bg-primary text-white'
                : done
                  ? 'bg-success text-white'
                  : 'sf-step-pending'
                }`}
              style={{ width: '32px', height: '32px', fontSize: '14px' }}
            >
              {done ? <Check size={16} /> : index + 1}
            </span>

            <span className="d-none d-sm-block">
              <span className="fw-bold small d-flex align-items-center gap-1">
                {step.title}
                {step.skipped && (
                  <span className="badge bg-success-subtle text-success-emphasis">{t('Skipped')}</span>
                )}
              </span>
              {step.hint && (
                <span className="text-muted d-block" style={{ fontSize: '11px' }}>
                  {step.hint}
                </span>
              )}
            </span>
          </button>

          {index < steps.length - 1 && (
            <span className="flex-grow-1 bg-secondary-subtle mx-2 mx-sm-3" style={{ height: '2px' }} />
          )}
        </React.Fragment>
      );
    })}
  </div>
);
