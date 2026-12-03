import React, { useState } from 'react';
import { Disc, Edit3, FileSpreadsheet, TriangleAlert } from 'lucide-react';
import { SearchablePicker } from '../../../shared/components/SearchablePicker';
import { TrackCover } from '../../../shared/components/TrackCover';
import { useBootstrap } from '../../../shared/context/BootstrapContext';
import type { SplitSheetSummary, TrackSummary } from '../../../shared/types/common';
import { emptyMetadata, type DataSourceType, type PublishingFormData, type TrackMetadata } from '../../types/publishing';
import { ManualEntrySource } from './sources/ManualEntrySource';
import { TrackPickList } from './TrackPickList';
import { trackUnavailableReason } from '../../trackAvailability';
import { t } from '../../../shared/lib/i18n';

export interface Step1Props {
  formData: PublishingFormData;
  catalogTracks: TrackSummary[];
  splitSheets: SplitSheetSummary[];
  splitSheetsLoading: boolean;
  onChangeDataSource: (type: DataSourceType) => void;
  onSelectRecording: (track: TrackSummary) => void;
  onSelectSplitSheet: (sheetId: number) => void;
  onUpdateMetadata: (patch: Partial<TrackMetadata>) => void;
  fieldError: (key: string) => string | undefined;
}

const SOURCES: Array<{
  type: DataSourceType;
  icon: typeof Disc;
  heading: string;
}> = [
  { type: 'established_split', icon: FileSpreadsheet, heading: t('From Existing Split Sheet') },
  { type: 'existing_release', icon: Disc, heading: t('From Existing Track') },
  { type: 'manual_entry', icon: Edit3, heading: t('Enter Data Manually') },
];

const formatDuration = (m: number, s: number) => `${m}:${String(s).padStart(2, '0')}`;

/** Which entry is selected, across both source tables. */
const selectionKey = (f: PublishingFormData) =>
  f.publishingTrackId != null ? `publishing_track:${f.publishingTrackId}`
    : f.trackId != null ? `track:${f.trackId}` : null;

/**
 * Step 1 — where the track's details come from.
 *
 * Was 747 lines with all three panels, their filtering and their mock data
 * inline. Each panel now lives in ./sources/ and this file routes between them.
 */
export const Step1DataSource: React.FC<Step1Props> = ({
  formData,
  catalogTracks,
  splitSheets,
  splitSheetsLoading,
  onChangeDataSource,
  onSelectRecording,
  onSelectSplitSheet,
  onUpdateMetadata,
  fieldError,
}) => {
  const selectedKey = selectionKey(formData);
  const { requestedTrackIds } = useBootstrap();
  const selectedSheet = splitSheets.find((s) => s.id === formData.splitSheetId) ?? null;
  const selectedTrack = catalogTracks.find((track) => track.id === formData.trackId) ?? null

  // Switching source resets this step (changeDataSource), so confirm first — but
  // only when there is something to lose: a picked track or sheet, or typed details.
  const blank = emptyMetadata();
  const hasProgress =
    formData.trackId != null ||
    formData.splitSheetId != null ||
    (Object.keys(blank) as (keyof TrackMetadata)[]).some(
      (key) => JSON.stringify(formData.metadata[key]) !== JSON.stringify(blank[key]),
    );

  const [pendingSource, setPendingSource] = useState<DataSourceType | null>(null);
  const pendingHeading = SOURCES.find((s) => s.type === pendingSource)?.heading;

  const requestSource = (type: DataSourceType) => {
    if (type === formData.dataSource) return;
    if (hasProgress) setPendingSource(type);
    else onChangeDataSource(type);
  };

  const confirmSource = () => {
    if (pendingSource) onChangeDataSource(pendingSource);
    setPendingSource(null);
  };

  return (
    <div className="d-flex flex-column gap-4 align-items-center">
      {/* Step Header */}
      <div style={{ maxWidth: '800px', width: 'stretch' }}>
        <h2 className="h5 fw-bold mb-1">{t('Track source')}</h2>
        <p className="text-muted small mb-0">
          {t('Each request registers one track. Choose where its details come from.')}
        </p>
      </div>

      <div className="row g-4 max-w-4xl" style={{ maxWidth: '800px', width: 'stretch' }}>
        <div className="d-flex flex-wrap gap-2">
          {SOURCES.map(({ type, icon: Icon, heading }, index) => {
            const active = formData.dataSource === type;
            return (
              <button
                key={type}
                type="button"
                onClick={() => requestSource(type)}
                className={`btn btn-sm flex-grow-1 d-flex align-items-center justify-content-center gap-2 rounded-pill ${active ? 'btn-primary' : 'btn-outline-secondary'}`}
              >
                <Icon size={16} />
                <span className="fw-bold">{heading}</span>
              </button>
            );
          })}
        </div>

        <div className="card">
          <div className='card-body'>
            {formData.dataSource === 'established_split' && (
              <>
                <div className="mb-3">
                  <label className="form-label small fw-bold text-uppercase text-secondary mb-2">
                    {t('Select Existing Split Sheet')} <span className="text-danger">*</span>
                  </label>
                  <p className="text-muted small mb-2">{t('You may select any split sheet you own, or any split sheet from other user having you as a member.')}</p>
                  <SearchablePicker<SplitSheetSummary>
                    items={splitSheets}
                    loading={splitSheetsLoading}
                    getKey={(s) => s.id}
                    getLabel={(s) => s.label}
                    getSearchText={(s) => [s.reference, s.iswc].filter(Boolean).join(' ')}
                    value={selectedSheet}
                    onSelect={(s) => onSelectSplitSheet(s.id)}
                    placeholder={t('Select an existing split sheet…')}
                    searchPlaceholder={t('Search by sheet name, internal number, or ISRC…')}
                    emptyMessage={t('No split sheets found')}
                    openUp
                    renderOption={(sheet) => (
                      <div className="d-flex align-items-start gap-2">
                        <div className="flex-grow-1">

                          {/* Main identity */}
                          <h6 className="fw-bold small mb-1">
                            {sheet.label}
                          </h6>

                          {/* Metadata */}
                          <div className="text-muted small mb-1">
                            {sheet.primaryArtist && (
                              <span>{sheet.primaryArtist}</span>
                            )}

                            {sheet.reference && (
                              <span className="ms-2">
                                {t('Ref: :reference', { reference: sheet.reference })}
                              </span>
                            )}

                            {sheet.iswc && (
                              <span className="ms-2">
                                ISWC: {sheet.iswc}
                              </span>
                            )}
                          </div>

                          {/* Status */}
                          <div className="d-flex flex-wrap gap-1">
                            {sheet.selectable ? (
                              <span className="badge text-bg-success">
                                {t('Available')}
                              </span>
                            ) : (
                              <span className="badge text-bg-danger">
                                {t('Unavailable')}
                              </span>
                            )}

                            {sheet.editable && (
                              <span className="badge text-bg-success">
                                {t('Editable')}
                              </span>
                            )}

                            {sheet.isMember && (
                              <span className="badge text-bg-primary">
                                {t('Member')}
                              </span>
                            )}

                            {!sheet.isMember && (
                              <span className="badge text-bg-secondary">
                                {t('Not a member')}
                              </span>
                            )}

                            {sheet.locked && (
                              <span className="badge text-bg-warning">
                                {t('Locked')}
                              </span>
                            )}

                            {!sheet.editable && (
                              <span className="badge text-bg-secondary">
                                {t('Read-only')}
                              </span>
                            )}
                          </div>

                          {/* Lock reason */}
                          {sheet.locked && sheet.reason && (
                            <div className="text-muted small mt-1">
                              <strong>{t('Lock reason:')}</strong> {sheet.reason}
                            </div>
                          )}
                        </div>
                      </div>
                    )}
                  />
                </div>

                {selectedSheet && (
                  <div className="mb-3">
                    <label className="form-label small fw-bold text-uppercase text-secondary mb-2">
                      {t('Select Track')} <span className="text-danger">*</span>
                    </label>
                    <p className="text-muted small mb-2">{t('Below are list of tracks which use the selected split sheet. Select the track data you want to use.')}</p>
                    <TrackPickList
                      tracks={selectedSheet.associatedTracks ?? []}
                      selectedKey={selectedKey}
                      onSelect={onSelectRecording}
                      emptyMessage={t('No recordings are attached to this split sheet yet.')}
                    />
                  </div>
                )}
              </>
            )}

            {formData.dataSource === 'existing_release' && (

              <div className="mb-3">
                  <label className="form-label small fw-bold text-uppercase text-secondary mb-2">
                    {t('Select Track')} <span className="text-danger">*</span>
                  </label>
                  <p className="text-muted small mb-2">{t('Please select a track from your releases.')}</p>
                  <SearchablePicker<TrackSummary>
                    items={catalogTracks}
                    getKey={(track) => track.id}
                    getLabel={(track) => track.title}
                    getSearchText={(track) => track.isrc ?? ''}
                    value={selectedTrack}
                    isDisabled={(track) => trackUnavailableReason(track, requestedTrackIds) !== null}
                    onSelect={onSelectRecording}
                    placeholder={t('Select an existing track…')}
                    searchPlaceholder={t('Search by track name or ISRC…')}
                    emptyMessage={t('No tracks match your search.')}
                    renderOption={(track) => (
                      <div className="d-flex align-items-center gap-2">
                        <TrackCover track={track} />
                        <div className="flex-grow-1">
                          <h6 className="fw-bold small mb-0">{track.title}</h6>
                          <p className="text-muted small mb-0">
                            {track.performer}
                            {(track.duration_minute > 0 || track.duration_second > 0) &&
                              ` · ${formatDuration(track.duration_minute, track.duration_second)}`}
                            {track.isrc && ` · ${track.isrc}`}
                          </p>
                          {trackUnavailableReason(track, requestedTrackIds) && (
                            <p className="text-danger small mb-0">{trackUnavailableReason(track, requestedTrackIds)}</p>
                          )}
                        </div>
                      </div>
                    )}
                  />
                </div>
            )}

            {formData.dataSource === 'manual_entry' && (
              <ManualEntrySource
                metadata={formData.metadata}
                onUpdate={onUpdateMetadata}
                fieldError={fieldError}
              />
            )}
          </div>
        </div>
      </div>

      {pendingSource && (
        <div className="modal d-block bg-dark bg-opacity-50" tabIndex={-1} onClick={() => setPendingSource(null)}>
          <div className="modal-dialog modal-dialog-centered" onClick={(e) => e.stopPropagation()}>
            <div className="modal-content shadow-lg border-0 rounded-4 p-4">
              <div className="d-flex align-items-start gap-3 mb-3">
                <TriangleAlert size={24} className="text-warning flex-shrink-0" />
                <div>
                  <h5 className="fw-bold mb-1">{t('Switch to “:source”?', { source: pendingHeading ?? '' })}</h5>
                  <p className="text-muted small mb-0">
                    {t('You might lose your progress. Switching clears the track, split sheet and details you have chosen in this step.')}
                  </p>
                </div>
              </div>
              <div className="d-flex justify-content-end gap-2">
                <button type="button" className="btn btn-outline-secondary btn-sm" onClick={() => setPendingSource(null)}>
                  {t('Cancel')}
                </button>
                <button type="button" className="btn btn-warning btn-sm fw-bold" onClick={confirmSource}>
                  {t('Switch anyway')}
                </button>
              </div>
            </div>
          </div>
        </div>
      )}
    </div>
  )
}
