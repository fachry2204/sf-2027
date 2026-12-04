/**
 * Audio metadata parsing and chunked upload.
 *
 * Ported from resources/views/partials/track-form-scripts.blade.php, which both
 * Blade forms include but the React mounts do not — so the window.* globals it
 * defines are unavailable here. Behaviour is preserved deliberately; the server
 * side of this handshake is unchanged.
 *
 * See docs/solutions/validation/client-side-audio-duration-parsing.md
 */

import { ApiRequestError, apiUrl, csrfToken, reportError } from './client';
import { t } from '../lib/i18n';
import type { Scope } from '../types/common';

export interface AudioMetadata {
  bitDepth: number;
  /** Seconds, from the binary header. May be 0 if headers were unreadable. */
  duration: number;
}

const ALLOWED_EXTENSIONS = ['wav', 'flac'];
const ALLOWED_BIT_DEPTHS = [16, 24];
const CHUNK_SIZE = 5 * 1024 * 1024;

/** Concurrent chunk uploads. The Blade fired all of them at once — a 500 MB file
 *  meant ~100 simultaneous requests. */
const UPLOAD_CONCURRENCY = 6;

export class AudioValidationError extends Error {
  constructor(message: string) {
    super(message);
    this.name = 'AudioValidationError';
  }
}

/* -------------------------------------------------------------------------- */
/* Header parsing                                                              */
/* -------------------------------------------------------------------------- */

/**
 * Reads duration and bit depth from the file's binary header.
 *
 * Chromium reports `Infinity` for `audio.duration` on large WAV/FLAC object URLs
 * because it cannot seek those containers, so the header is the reliable source.
 */
export async function parseAudioMetadata(file: File): Promise<AudioMetadata> {
  const ext = file.name.split('.').pop()?.toLowerCase() ?? '';
  if (!ALLOWED_EXTENSIONS.includes(ext)) {
    throw new AudioValidationError(t('File extension must be WAV or FLAC.'));
  }

  const buffer = await file.slice(0, 2048).arrayBuffer();
  const view = new DataView(buffer);
  const ascii = (offset: number, length: number) =>
    Array.from({ length }, (_, i) => String.fromCharCode(view.getUint8(offset + i))).join('');

  let bitDepth = 0;
  let duration = 0;

  if (ext === 'wav') {
    if (ascii(0, 4) !== 'RIFF' || ascii(8, 4) !== 'WAVE') {
      throw new AudioValidationError(t('Invalid WAV file header.'));
    }

    let offset = 12;
    let fmtFound = false;
    let sampleRate = 0;
    let channels = 0;
    let dataSize = 0;

    while (offset < buffer.byteLength - 8) {
      const chunkId = ascii(offset, 4);
      const chunkSize = view.getUint32(offset + 4, true);

      if (chunkId === 'fmt ') {
        fmtFound = true;
        channels = view.getUint16(offset + 10, true);
        sampleRate = view.getUint32(offset + 12, true);
        bitDepth = view.getUint16(offset + 22, true);
      } else if (chunkId === 'data') {
        dataSize = chunkSize;
      }
      offset += 8 + chunkSize;
    }

    if (!fmtFound) throw new AudioValidationError(t('No fmt chunk found in WAV file.'));
    if (!ALLOWED_BIT_DEPTHS.includes(bitDepth)) {
      throw new AudioValidationError(
        t('Unsupported bit depth: :bit_depth-bit. Only 16-bit or 24-bit files are allowed.', { bit_depth: bitDepth }),
      );
    }

    // A streamed WAV can declare size 0; fall back to what is actually there.
    if (dataSize === 0) dataSize = file.size - offset;

    if (sampleRate && channels && bitDepth && dataSize) {
      duration = dataSize / (sampleRate * channels * (bitDepth / 8));
    }
  } else {
    if (ascii(0, 4) !== 'fLaC') throw new AudioValidationError(t('Invalid FLAC file signature.'));

    // STREAMINFO packs sample rate (20b), channels (3b), bit depth (5b) and
    // total samples (36b) across bytes 18-25, big-endian.
    const hi = view.getUint32(18, false);
    const lo = view.getUint32(22, false);

    const sampleRate = hi >>> 12;
    bitDepth = ((hi >>> 4) & 0x1f) + 1;
    const totalSamples = (BigInt(hi & 0x0f) << 32n) | BigInt(lo);

    if (!ALLOWED_BIT_DEPTHS.includes(bitDepth)) {
      throw new AudioValidationError(
        t('Unsupported bit depth: :bit_depth-bit. Only 16-bit or 24-bit files are allowed.', { bit_depth: bitDepth }),
      );
    }

    if (sampleRate && totalSamples) duration = Number(totalSamples) / sampleRate;
  }

  return { bitDepth, duration };
}

/**
 * Duration in whole seconds.
 *
 * Prefers the <audio> element, which is authoritative when it works, and falls
 * back to the header value when it reports Infinity/NaN or errors outright.
 */
export async function resolveDuration(file: File, headerDuration: number): Promise<number> {
  const url = URL.createObjectURL(file);
  const audio = document.createElement('audio');

  try {
    const playerDuration = await new Promise<number>((resolve) => {
      audio.onloadedmetadata = () => resolve(audio.duration);
      audio.onerror = () => resolve(NaN);
      audio.src = url;
    });

    if (Number.isFinite(playerDuration) && playerDuration > 0) return Math.round(playerDuration);
    if (headerDuration > 0) return Math.round(headerDuration);
    return 0;
  } finally {
    URL.revokeObjectURL(url);
    audio.src = '';
  }
}

/* -------------------------------------------------------------------------- */
/* Upload                                                                      */
/* -------------------------------------------------------------------------- */

async function sha256(buffer: ArrayBuffer): Promise<string> {
  const digest = await crypto.subtle.digest('SHA-256', buffer);
  return Array.from(new Uint8Array(digest))
    .map((b) => b.toString(16).padStart(2, '0'))
    .join('');
}

/** Bounded-concurrency map. Workers pull from a shared cursor as they free up. */
async function pool<T>(items: T[], limit: number, fn: (item: T, index: number) => Promise<void>): Promise<void> {
  let cursor = 0;
  const workers = Array.from({ length: Math.min(limit, items.length) }, async () => {
    while (cursor < items.length) {
      const index = cursor++;
      await fn(items[index], index);
    }
  });
  await Promise.all(workers);
}

async function postForm(path: string, body: FormData): Promise<Record<string, unknown>> {
  let res: Response;
  try {
    res = await fetch(apiUrl(path), {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': csrfToken(),
      },
      body,
    });
  } catch (e) {
    const raw = e instanceof Error ? `${e.name}: ${e.message}` : String(e);
    reportError({ status: 0, path, message: raw });
    // Typed so callers can tell a dropped send (status 0) from an HTTP failure.
    throw new ApiRequestError(0, `${t('Network error. Check your connection and try again.')} (${raw})`);
  }

  if (!res.ok) {
    reportError({ status: res.status, path, message: `HTTP ${res.status}` });
    if (res.status === 413) throw new Error(t('File is too large. Make sure your file is less than 5 MB.'));

    // The /v2/session endpoints return the real reason in `message`. Prefer it
    // over a bare status so a format/bit-depth/duration rejection reads as the
    // validation it is, not as "Upload failed (422)".
    let message: string | null = null;
    try {
      const type = res.headers.get('content-type') ?? '';
      if (type.includes('application/json')) {
        const data = (await res.json()) as { message?: unknown; errors?: Record<string, unknown> };
        const bodyMessage = data?.message;
        if (typeof bodyMessage === 'string' && bodyMessage) {
          message = bodyMessage;
        } else if (data?.errors) {
          const first = Object.values(data.errors).flat().find((m) => typeof m === 'string');
          if (first) message = first;
        }
      }
    } catch {
      // Fall through to the status-only message below.
    }

    throw new Error(message ?? t('Upload failed (:status).', { status: res.status }));
  }
  return (await res.json()) as Record<string, unknown>;
}

export interface UploadResult {
  /** Server-side temp name — goes into the track's fullAudio.temp / trimmedAudio.temp. */
  tempName: string;
  duration: number;
  bitDepth: number;
}

export interface UploadOptions {
  type: 'full' | 'trimmed';
  /** Picks the route group: staff may have no verified customer profile. */
  scope?: Scope;
  onProgress?: (fraction: number) => void;
  signal?: AbortSignal;
}

/**
 * Validate, chunk, upload and merge.
 *
 * Progress is completed-chunks / total-chunks. The Blade set overlayProgress to 0
 * and never updated it, so this is genuinely new — and it only means anything
 * because uploads are now bounded; with every chunk in flight at once the bar
 * would jump straight from 0 to 100.
 */
export async function uploadAudioFile(file: File, options: UploadOptions): Promise<UploadResult> {
  const { type, scope = 'customer', onProgress, signal } = options;
  const base = scope === 'admin' ? '/admin/tracks/chunk' : '/tracks/chunk';

  const metadata = await parseAudioMetadata(file);
  const duration = await resolveDuration(file, metadata.duration);

  // Rejected before sending anything; the server enforces the same limit.
  if (type === 'trimmed' && (metadata.duration || duration) > 59) {
    throw new AudioValidationError(
      t('This file is :duration seconds long. The short version may be at most 59 seconds.', {
        duration: Math.ceil(metadata.duration || duration),
      }),
    );
  }

  onProgress?.(0);

  // Chunks are sliced from this in-memory copy, not from the File: the browser
  // reads a File lazily at send time, so an edited/moved source (or a lapsed
  // Android cloud grant) would abort every chunk as "Failed to fetch". Hashing
  // already needed the whole buffer, so peak memory is unchanged.
  let buffer: ArrayBuffer;
  try {
    buffer = await file.arrayBuffer();
  } catch {
    throw new AudioValidationError(t('This file can no longer be read. Please select it again.'));
  }

  const hash = await sha256(buffer);
  const tempName = (Math.random() + 1).toString(36).substring(7);
  const totalChunks = Math.ceil(file.size / CHUNK_SIZE);
  const indices = Array.from({ length: totalChunks }, (_, i) => i);

  let completed = 0;

  await pool(indices, UPLOAD_CONCURRENCY, async (index) => {
    if (signal?.aborted) throw new Error(t('Upload cancelled.'));

    const chunk = new Blob([buffer.slice(index * CHUNK_SIZE, (index + 1) * CHUNK_SIZE)]);
    const form = new FormData();
    form.append('chunk', chunk);
    form.append('index', String(index));
    form.append('filename', tempName);

    await postForm(base, form);

    completed += 1;
    onProgress?.(completed / totalChunks);
  });

  const merge = new FormData();
  merge.append('filename', tempName);
  merge.append('totalchunks', String(totalChunks));
  merge.append('hash', hash);
  merge.append('type', type);

  const result = await postForm(`${base}/merge`, merge);
  if (result.success !== true) {
    throw new Error(typeof result.errors === 'string' ? result.errors : t('Merge failed.'));
  }

  onProgress?.(1);

  return { tempName, duration, bitDepth: metadata.bitDepth };
}
