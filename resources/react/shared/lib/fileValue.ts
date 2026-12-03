import type { AudioFileValue, FileValue } from '../types/common';

export const EMPTY_FILE_VALUE: FileValue = { file: null, name: '', size: 0, url: '' };

export interface PersistedFileRef {
  name?: string | null;
  size?: number | null;
  url?: string | null;
}

/** Whether a file satisfies an `<input accept>`-style list (e.g. ".jpg,.png" or "image/*"). */
export function fileMatchesAccept(file: File, accept?: string): boolean {
  if (!accept) return true;
  const rules = accept.split(',').map((s) => s.trim().toLowerCase()).filter(Boolean);
  if (rules.length === 0) return true;

  const name = file.name.toLowerCase();
  const type = file.type.toLowerCase();

  return rules.some((rule) => {
    if (rule.startsWith('.')) return name.endsWith(rule);
    if (rule.endsWith('/*')) return type.startsWith(rule.slice(0, -1));
    return type === rule;
  });
}

/** Build a FileValue and mint a blob URL for immediate preview. */
export function toFileValue(file: File | null): FileValue {
  if (!file) return { file: null, name: '', size: 0, url: '' };
  return { file, name: file.name, size: file.size, url: URL.createObjectURL(file) };
}

/**
 * Copy a picked file into memory.
 *
 * The browser reads a picked File lazily, when the request is sent. If the file
 * was edited, moved or deleted in the meantime — or, on Android, its cloud-picker
 * grant lapsed — the send aborts as "Failed to fetch" (Chrome:
 * net::ERR_UPLOAD_FILE_CHANGED) before reaching the server, and every retry
 * fails the same way. An in-memory copy cannot change under us.
 *
 * Rejects (NotReadableError) when the file is already unreadable.
 */
export async function snapshotFile(file: File): Promise<File> {
  return new File([await file.arrayBuffer()], file.name, { type: file.type, lastModified: file.lastModified });
}

/** Revoke a blob URL, leaving server URLs untouched. */
export function revokeFileUrl(url: string | null | undefined): void {
  if (url && url.startsWith('blob:')) URL.revokeObjectURL(url);
}

/** Replace a staged value with the persisted reference returned by save/refresh. */
export function adoptFileValue(prev: FileValue, next: PersistedFileRef | undefined): FileValue {
  revokeFileUrl(prev.url);
  return { file: null, name: next?.name ?? '', size: next?.size ?? 0, url: next?.url ?? '' };
}

export function adoptAudioValue(prev: AudioFileValue, next: PersistedFileRef | undefined): AudioFileValue {
  revokeFileUrl(prev.url);
  return { file: null, name: next?.name ?? '', size: next?.size ?? 0, url: next?.url ?? '', temp: '', duration: prev.duration };
}
