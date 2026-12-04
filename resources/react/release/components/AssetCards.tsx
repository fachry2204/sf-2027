import React from 'react';
import { sfIcon } from '../../shared/components/SfIcon';
import { t } from '../../shared/lib/i18n';
import type { FileValue } from '../../shared/types/common';

const Success = sfIcon('success');
const Trash = sfIcon('trash');
const Refresh = sfIcon('refresh');
const Audio = sfIcon('audio');

export const assetLabel = (icon: string, text: string) => {
  const Icon = sfIcon(icon);
  return <><Icon size={22} className="me-2" />{text}</>;
};

const meta = (value: FileValue, extra: string) =>
  [value.size > 0 ? `${(value.size / (1024 * 1024)).toFixed(2)} MB` : '', extra].filter(Boolean).join(' • ');

const TrashButton = ({ onClick, disabled }: { onClick: () => void; disabled?: boolean }) => (
  <button type="button" className="sf-wz-trash" onClick={onClick} disabled={disabled} aria-label={t('Remove File')} title={t('Remove File')}>
    <Trash size={20} />
  </button>
);

const Ready = ({ children }: { children: React.ReactNode }) => (
  <div className="sf-wz-ready"><Success size={16} />{children}</div>
);

export const CoverCard = ({ value, replace, remove }: { value: FileValue; replace: () => void; remove: () => void }) => (
  <div className="sf-wz-cover">
    {value.url && <img src={value.url} alt={t('preview')} />}
    <div className="sf-wz-cover-info">
      <div className="sf-wz-file-name">{value.name || t('Current file')}</div>
      {/* Dimensions only for a file picked now: only those passed the 3000x3000 check here. */}
      <div className="sf-wz-file-meta"><Success size={16} />{meta(value, value.file ? '3000 × 3000 px' : '')}</div>
      <Ready>{t('Cover uploaded')}</Ready>
      <button type="button" className="btn btn-outline-secondary" onClick={replace}><Refresh size={18} className="me-2" />{t('Replace File')}</button>
    </div>
    <TrashButton onClick={remove} />
  </div>
);

export const AudioCard = ({ value, ready, busy, remove }: { value: FileValue; ready: string; busy: boolean; remove: () => void }) => {
  const ext = /\.(wav|flac)$/i.exec(value.name)?.[1].toUpperCase() ?? '';
  return (
    <div className="sf-wz-audio">
      <div className="d-flex align-items-center gap-3">
        <div className="sf-wz-badge"><Audio size={28} />{ext && <span>{ext}</span>}</div>
        <div className="flex-grow-1 min-w-0">
          <div className="sf-wz-file-name">{value.name || t('Current file')}</div>
          <div className="sf-wz-file-meta">{meta(value, ext)}</div>
        </div>
        {!busy && <Success size={22} />}
        <TrashButton onClick={remove} disabled={busy} />
      </div>
      {value.url && <audio controls src={value.url} />}
      {!busy && <Ready>{ready}</Ready>}
    </div>
  );
};

export const FormatNote = ({ children }: { children: React.ReactNode }) => {
  const Info = sfIcon('info');
  return <div className="sf-wz-format"><Info size={20} /><span><strong>{t('Format:')}</strong> {children}</span></div>;
};
