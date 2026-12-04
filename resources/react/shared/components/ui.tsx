import React, { useRef, useState } from 'react';
import { Check } from 'lucide-react';
import { sfIcon } from './SfIcon';
import type { FileValue } from '../types/common';
import { fileMatchesAccept } from '../lib/fileValue';
import { t } from '../lib/i18n';

export const FormGroup = ({
  label,
  children,
  required = false,
  helpText,
  error,
  classes,
}: {
  label: React.ReactNode;
  children: React.ReactNode;
  required?: boolean;
  helpText?: string;
  error?: string;
  classes?: string
}) => (
  <div className={`mb-3 ${classes}`}>
    <label className="form-label fw-bold text-uppercase" style={{ fontSize: '11px', letterSpacing: '0.05em' }}>
      {label} {required && <span className="text-danger">*</span>}
    </label>
    {children}
    {error
      ? <div className="invalid-feedback d-block" style={{ fontSize: '12px' }}>{error}</div>
      : helpText && <div className="form-text mt-1" style={{ fontSize: '12px' }}>{helpText}</div>}
  </div>
);

export const Input = ({ error, className, ...props }: React.InputHTMLAttributes<HTMLInputElement> & { error?: boolean }) => (
  <input
    {...props}
    className={`form-control shadow-sm ${error ? 'is-invalid' : ''} ${className || ''}`}
  />
);

export const Select = ({ error, className, children, ...props }: React.SelectHTMLAttributes<HTMLSelectElement> & { error?: boolean }) => (
  <select
    {...props}
    className={`form-select shadow-sm ${error ? 'is-invalid' : ''} ${className || ''}`}
  >
    {children}
  </select>
);

export interface FileDropzoneProps {
  label: string;
  accept?: string;
  value: FileValue;
  onChange: (value: FileValue) => void;
  icon?: React.ComponentType<{ size?: number }>;
  helpText?: string;
  disabled?: boolean;
  slot?: React.ReactNode;
  /** Replaces the whole filled state; the box is then no longer click-to-browse. */
  renderFilled?: (actions: { replace: () => void; remove: () => void }) => React.ReactNode;
}

export const FileDropzone = ({
  label,
  accept,
  value,
  onChange,
  icon: Icon = sfIcon('upload'),
  helpText,
  disabled = false,
  slot,
  renderFilled,
}: FileDropzoneProps) => {
  const inputRef = useRef<HTMLInputElement>(null);
  const [dragging, setDragging] = useState(false);
  const [error, setError] = useState<string | null>(null);

  // The dropzone is presentational: it emits { file, name, size, url: '' } and
  // the parent mints the blob via toFileValue(). Keeping the blob out of this
  // component avoids the premature-revoke race when audio uploads async.
  const select = (file: File | null) => {
    if (file && !fileMatchesAccept(file, accept)) {
      setError(t('Choose a file with one of these types: :types', { types: accept ?? '' }));
      return;
    }
    setError(null);
    onChange(file ? { file, name: file.name, size: file.size, url: '' } : { file: null, name: '', size: 0, url: '' });
  };

  const handleInput = (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0] ?? null;
    if (file) select(file);
    e.target.value = '';
  };

  const handleDrop = (e: React.DragEvent<HTMLDivElement>) => {
    e.preventDefault();
    setDragging(false);
    const file = e.dataTransfer.files?.[0] ?? null;
    if (file && !disabled) select(file);
  };

  const remove = (e: React.MouseEvent) => {
    e.stopPropagation();
    select(null);
  };

  const filled = Boolean(value.file) || Boolean(value.url);
  const stagedImage = value.file ? value.file.type.startsWith('image/') : false;
  const existingImage = !value.file && /\.(jpe?g|png)$/i.test(value.name);

  if (filled && renderFilled) {
    return (
      <div className="w-100" onDragOver={(e) => e.preventDefault()} onDrop={handleDrop}>
        <input type="file" className="d-none" accept={accept} ref={inputRef} onChange={handleInput} disabled={disabled} />
        {renderFilled({ replace: () => inputRef.current?.click(), remove: () => select(null) })}
        {error && <div className="text-danger small mt-2">{error}</div>}
      </div>
    );
  }

  return (
    <div
      className={`w-100 h-100 rounded p-4 d-flex flex-column align-items-center justify-content-center border-dashed text-center ${
        filled ? 'border-primary bg-primary bg-opacity-10' : 'border-secondary bg-light'
      } ${disabled ? 'opacity-50' : ''} ${dragging ? 'border-primary border-2' : ''}`}
      style={{ cursor: disabled ? 'not-allowed' : 'pointer', borderStyle: 'dashed' }}
      onClick={() => !disabled && inputRef.current?.click()}
      onDragOver={(e) => {
        e.preventDefault();
        if (!disabled) setDragging(true);
      }}
      onDragLeave={() => setDragging(false)}
      onDrop={handleDrop}
    >
      <input
        type="file"
        className="d-none"
        accept={accept}
        ref={inputRef}
        onChange={handleInput}
        disabled={disabled}
      />

      {value.file ? (
        <div className="d-flex flex-column align-items-center w-100">
          {stagedImage && value.url ? (
            <div className="mb-3 rounded overflow-hidden shadow-sm" style={{ width: '120px', height: '120px' }}>
              <img src={value.url} alt={t('preview')} className="w-100 h-100 object-fit-cover" />
            </div>
          ) : (
            <div className="rounded-circle bg-primary text-dark d-flex align-items-center justify-content-center mb-2" style={{ width: '48px', height: '48px' }}>
              <Check size={24} />
            </div>
          )}
          <p className="fw-bold mb-0 text-truncate" style={{ maxWidth: '200px', fontSize: '14px' }}>{value.name}</p>
          <p className="text-muted small mt-1 mb-0">{value.size > 0 ? `${(value.size / (1024 * 1024)).toFixed(2)} MB` : ''}</p>
          {slot}
          {!disabled && (
            <button type="button" onClick={remove} className="btn btn-link text-danger p-0 mt-2 text-decoration-none fw-bold" style={{ fontSize: '12px' }}>
              {t('Remove File')}
            </button>
          )}
        </div>
      ) : value.url ? (
        <div className="d-flex flex-column align-items-center w-100">
          {existingImage ? (
            <div className="mb-3 rounded overflow-hidden shadow-sm" style={{ width: '120px', height: '120px' }}>
              <img src={value.url} alt={t('current')} className="w-100 h-100 object-fit-cover" />
            </div>
          ) : (
            <div className="rounded-circle bg-primary text-dark d-flex align-items-center justify-content-center mb-2" style={{ width: '48px', height: '48px' }}>
              <Check size={24} />
            </div>
          )}
          <p className="fw-bold mb-0 text-truncate" style={{ maxWidth: '200px', fontSize: '14px' }}>{value.name || t('Current file')}</p>
          {value.size > 0 && (
            <p className="text-muted small mt-1 mb-0">{(value.size / (1024 * 1024)).toFixed(2)} MB</p>
          )}
          <p className="text-muted mt-1 mb-0" style={{ fontSize: '12px' }}>{t('Click to replace')}</p>
          {slot}
          {!disabled && (
            <button type="button" onClick={remove} className="btn btn-link text-danger p-0 mt-2 text-decoration-none fw-bold" style={{ fontSize: '12px' }}>
              {t('Remove File')}
            </button>
          )}
        </div>
      ) : (
        <div className="d-flex flex-column align-items-center">
          <div className="rounded-circle bg-secondary bg-opacity-10 text-secondary d-flex align-items-center justify-content-center mb-2" style={{ width: '48px', height: '48px' }}>
            <Icon size={36} />
          </div>
          <p className="fw-bold mb-0" style={{ fontSize: '14px' }}>{label}</p>
          {helpText && <p className="text-muted small mt-1 mb-0 text-center">{helpText}</p>}
        </div>
      )}
      {error && <div className="text-danger small mt-2">{error}</div>}
    </div>
  );
};
