/**
 * HTTP client for /v2/session.
 *
 * Authentication is the Laravel SESSION COOKIE — no tokens, no Authorization
 * header. Three details `fetch` gets wrong by default are handled here once:
 *
 *  1. `credentials: 'same-origin'` so the cookie is actually sent.
 *  2. `X-Requested-With: XMLHttpRequest`. jQuery sets this automatically, which is
 *     why resources/js/functions.js never had to. fetch does NOT. Without it
 *     Laravel's Authenticate middleware answers an expired session with a 302 to
 *     the login page instead of a 401, and we parse login HTML as JSON.
 *  3. `X-CSRF-TOKEN` from the meta tag on every mutating call.
 *
 * Status handling mirrors resources/js/functions.js so React and Blade report
 * identical errors for identical failures.
 */

import type { ApiError } from '../types/common';
import { t } from '../lib/i18n';

const BASE = '/v2/session';

/* -------------------------------------------------------------------------- */
/* Errors                                                                      */
/* -------------------------------------------------------------------------- */

export class ApiRequestError extends Error {
  readonly status: number;
  readonly part: ApiError['part'];
  readonly position: number | null;
  readonly errors: Record<string, string[]>;

  constructor(status: number, message: string, detail?: Partial<ApiError>) {
    super(message);
    this.name = 'ApiRequestError';
    this.status = status;
    this.part = detail?.part ?? null;
    this.position = detail?.position ?? null;
    this.errors = detail?.errors ?? {};
  }
}

/**
 * 401 / 419. Separated because it is recoverable and the recovery is unusual:
 * these wizards are long, so a user can sit on step 4 past the session lifetime
 * and have the next save rejected. Reloading would destroy everything they typed,
 * so callers keep state in memory and let the user re-authenticate elsewhere.
 */
export class SessionExpiredError extends ApiRequestError {
  constructor(status: number, message: string) {
    super(status, message);
    this.name = 'SessionExpiredError';
  }
}

/** Thrown when an endpoint does not exist yet. Callers degrade rather than fail. */
export class NotImplementedError extends ApiRequestError {
  constructor(path: string) {
    super(404, t('Endpoint not available yet: :path', { path }));
    this.name = 'NotImplementedError';
  }
}

/* -------------------------------------------------------------------------- */
/* Error reporting seam                                                        */
/* -------------------------------------------------------------------------- */

/**
 * Single place every API failure passes through.
 *
 * Logs to the console and forwards to the server log, because a customer's
 * console is out of our reach.
 *
 * The signature is deliberately narrow: status, path and message only. Never pass
 * a request body or a songwriter object — those carry KTP numbers, phone numbers
 * and email addresses.
 */
export function reportError(ctx: { status: number; path: string; message: string }): void {
  console.error('[api]', ctx);
  // 422 is the user's validation to fix, not a fault worth a log line.
  if (ctx.status === 422 || ctx.path === REPORT_PATH) return;
  try {
    // Plain fetch, not request(): a failing report must never report itself.
    // keepalive lets it outlive a page the user is already leaving.
    void fetch(`${BASE}${REPORT_PATH}`, {
      method: 'POST',
      credentials: 'same-origin',
      keepalive: true,
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': csrfToken(),
      },
      body: JSON.stringify({ ...ctx, page: window.location.pathname, online: navigator.onLine }),
    }).catch(() => undefined);
  } catch {
    // Reporting is best effort.
  }
}

const REPORT_PATH = '/common/client-errors';

/* -------------------------------------------------------------------------- */
/* Request                                                                     */
/* -------------------------------------------------------------------------- */

function csrfToken(): string {
  return document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
}

/** Mirrors the status map in resources/js/functions.js. */
const STATUS_MESSAGES: Record<number, string> = {
  401: t('Unauthorized. Please refresh the page or login again.'),
  403: t("Access forbidden. You don't have enough permission."),
  413: t('File is too large. Make sure your file is less than 5 MB.'),
  419: t('CSRF token mismatch. Please refresh the page and try again.'),
  500: t('Internal server error. Please try again later.'),
  502: t('Bad gateway error. Please try again later.'),
  504: t('Server timeout. Please try again later.'),
};

async function parseBody(res: Response): Promise<unknown> {
  const type = res.headers.get('content-type') ?? '';
  if (!type.includes('application/json')) return null;
  try {
    return await res.json();
  } catch {
    return null;
  }
}

async function handle<T>(res: Response, path: string): Promise<T> {
  const body = (await parseBody(res)) as (Partial<ApiError> & Record<string, unknown>) | null;

  if (res.ok) return body as T;

  if (res.status === 404) throw new NotImplementedError(path);

  const message =
    (typeof body?.message === 'string' && body.message) ||
    STATUS_MESSAGES[res.status] ||
    t('Request failed (:status).', { status: res.status });

  reportError({ status: res.status, path, message });

  if (res.status === 401 || res.status === 419) {
    throw new SessionExpiredError(
      res.status,
      t('Your session expired. Sign in again in another tab, then try saving once more — your work is still here.'),
    );
  }

  // Laravel's default validation shape is {message, errors}; ours adds part/position.
  throw new ApiRequestError(res.status, message, {
    part: (body?.part as ApiError['part']) ?? null,
    position: typeof body?.position === 'number' ? body.position : null,
    errors: (body?.errors as Record<string, string[]>) ?? {},
  });
}

async function request<T>(method: string, path: string, body?: unknown): Promise<T> {
  const isForm = body instanceof FormData;

  const headers: Record<string, string> = {
    Accept: 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
  };
  if (method !== 'GET') headers['X-CSRF-TOKEN'] = csrfToken();
  // Let the browser set the multipart boundary; setting Content-Type breaks FormData.
  if (!isForm && body !== undefined) headers['Content-Type'] = 'application/json';

  // Serialize first, so a body that cannot be JSON-encoded (circular ref,
  // BigInt) is reported as a client bug rather than as a network failure.
  let serializedBody: FormData | string | undefined;
  if (isForm) {
    serializedBody = body as FormData;
  } else if (body !== undefined) {
    try {
      serializedBody = JSON.stringify(body);
    } catch (e) {
      reportError({ status: 0, path, message: e instanceof Error ? e.message : String(e) });
      throw new ApiRequestError(0, t('Could not prepare the request. Please try again.'));
    }
  }

  let res: Response;
  try {
    res = await fetch(`${BASE}${path}`, {
      method,
      credentials: 'same-origin',
      headers,
      body: serializedBody,
    });
  } catch (e) {
    // Surface the browser's own reason (e.g. "Failed to fetch", "Load failed") so support can tell failures apart.
    const raw = e instanceof Error ? `${e.name}: ${e.message}` : String(e);
    const message = `${t('Network error. Check your connection and try again.')} (${raw})`;
    reportError({ status: 0, path, message: raw });
    throw new ApiRequestError(0, message);
  }

  return handle<T>(res, path);
}

export const apiGet = <T>(path: string) => request<T>('GET', path);
export const apiPost = <T>(path: string, body?: unknown) => request<T>('POST', path, body);
export const apiPut = <T>(path: string, body?: unknown) => request<T>('PUT', path, body);
export const apiDelete = <T>(path: string) => request<T>('DELETE', path);

/**
 * For endpoints the backend has not built yet: return a fallback on 404 instead
 * of failing. Each call site goes live the moment its endpoint ships, with no
 * frontend change.
 */
export async function withFallback<T>(promise: Promise<T>, fallback: T): Promise<T> {
  try {
    return await promise;
  } catch (e) {
    if (e instanceof NotImplementedError) return fallback;
    throw e;
  }
}

/** Raw URL builder, for XHR uploads that cannot go through fetch. */
export const apiUrl = (path: string) => `${BASE}${path}`;
export { csrfToken };
