import React from 'react';
import { SplitSheetPicker } from '../../../shared/components/SplitSheetPicker';
import type { Songwriter, SplitSheetSummary } from '../../../shared/types/common';
import type { PublishingFormData } from '../../types/publishing';
import { t } from '../../../shared/lib/i18n';

export interface Step2Props {
  formData: PublishingFormData;
  splitSheets: SplitSheetSummary[];
  splitSheetsLoading: boolean;
  onSelectSplitSheet: (sheetId: number | null) => void;
  onChangeSongwriters: (songwriters: Songwriter[]) => void;
  scopedErrors: (prefix: string) => Record<string, string[]>;
  fieldError: (key: string) => string | undefined;
}

/**
 * Step 2 — declare the split and the licensing terms.
 *
 * Two mutually exclusive modes, chosen from one dropdown:
 *
 *   Load an existing sheet — its terms are already agreed, so members are shown
 *                            read-only in full.
 *   New split sheet        — the roster is editable and is created with this
 *                            request.
 *
 * Switching back to "New split sheet" must stay possible: picking a sheet by
 * mistake would otherwise be unrecoverable without restarting the wizard.
 */
export const Step2SplitSelection: React.FC<Step2Props> = ({
  formData,
  splitSheets,
  splitSheetsLoading,
  onSelectSplitSheet,
  onChangeSongwriters,
  scopedErrors,
  fieldError,
}) => {
  // Eligibility (ready needs ownership or membership, established needs
  // membership) is decided by the backend's `selectable` flag.
  const selectedSheet = splitSheets.find((s) => s.id === formData.splitSheetId) ?? null;

  return (
    <div className="d-flex flex-column gap-4 align-items-center">
      {/* Step Header */}
      <div style={{ maxWidth: '800px', width: 'stretch' }}>
        <h2 className="h5 fw-bold mb-1">{t('Split sheet & terms')}</h2>
        <p className="text-muted small mb-0">
          {t('Declare who wrote the composition and what share each writer holds.')}
        </p>
      </div>

      <div className="row g-4 max-w-4xl" style={{ maxWidth: '800px', width: 'stretch' }}>
        <SplitSheetPicker
          source='publishing'
          title={t('Split Sheet')}
          splitSheets={splitSheets}
          splitSheetsLoading={splitSheetsLoading}
          selectedSplitSheet={selectedSheet}
          selectedSplitSheetId={formData.splitSheetId}
          songwriters={formData.songwriters}
          requireOwnerFirst={true}
          allowSheetEditing={true}
          instrumental={formData.metadata.instrumental}
          lockSheet={formData.dataSource === 'established_split'}
          allowCreateNew={formData.dataSource !== 'existing_release'}
          onSelectSplitSheet={onSelectSplitSheet}
          onChangeSongwriters={onChangeSongwriters}
          scopedErrors={scopedErrors}
        />
      </div>
    </div>
  );
};
