/**
 * Toast notifications.
 *
 * Wraps Lobibox, which is what the rest of the app uses, so React and Blade look
 * identical. Lobibox is loaded per-page by the Blade mount; if it is missing we
 * fall back to console rather than throwing, because a failed notification must
 * never be worse than the thing it was reporting.
 */

type ToastType = 'success' | 'error' | 'warning' | 'info';

const ICONS: Record<ToastType, string> = {
  success: 'bi bi-check-circle',
  error: 'bi bi-exclamation-triangle',
  warning: 'bi bi-exclamation-circle',
  info: 'bi bi-info-circle',
};

export function notify(type: ToastType, msg: string): void {
  if (typeof Lobibox !== 'undefined' && Lobibox?.notify) {
    Lobibox.notify(type, {
      msg,
      size: 'mini',
      rounded: true,
      position: 'top right',
      icon: ICONS[type],
      pauseDelayOnHover: true,
      // Errors stay until dismissed. A validation failure that vanishes after
      // three seconds is worse than no message, because the user cannot re-read it.
      delay: type === 'error' ? false : 3000,
    });
    return;
  }

  if (type === 'error') console.error(`[toast] ${msg}`);
  else console.info(`[toast] ${msg}`);
}
