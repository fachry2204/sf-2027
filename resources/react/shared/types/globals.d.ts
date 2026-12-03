/**
 * Globals provided by the Blade layout rather than npm.
 *
 * Lobibox is loaded per-page (see customer/releases/create.blade.php), so the
 * React wizard mounts must include it too — otherwise `notify()` silently falls
 * back to console.
 */
declare global {
  interface LobiboxNotifyOptions {
    msg: string;
    size?: 'mini' | 'normal' | 'large';
    rounded?: boolean;
    position?: string;
    icon?: string;
    pauseDelayOnHover?: boolean;
    delay?: number | false;
  }

  const Lobibox:
    | {
        notify: (type: 'success' | 'error' | 'warning' | 'info', options: LobiboxNotifyOptions) => void;
      }
    | undefined;
}

export {};
