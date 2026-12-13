/**
 * Notifications: failures and warnings open a modal, the rest are toasts.
 *
 * Toasts wrap Lobibox, which is what the rest of the app uses, so React and Blade look
 * identical. Lobibox is loaded per-page by the Blade mount; if it is missing we
 * fall back to console rather than throwing, because a failed notification must
 * never be worse than the thing it was reporting.
 */

import { t } from './i18n';

type ToastType = 'success' | 'error' | 'warning' | 'info';

export interface NotifyDetails {
  title?: string;
  file?: string;
  hint?: string;
  items?: string[];
}

const ICONS: Record<ToastType, string> = {
  success: 'bi bi-check-circle',
  error: 'bi bi-exclamation-triangle',
  warning: 'bi bi-exclamation-circle',
  info: 'bi bi-info-circle',
};

const el = (tag: string, className: string, text = '') => {
  const node = document.createElement(tag);
  node.className = className;
  node.textContent = text; // textContent only: messages carry file names.
  return node;
};

/** Scrollable bullet list of what is still missing. */
const bullets = (items: string[]) => {
  const list = el('ul', 'sf-dlg-need');
  list.tabIndex = 0; // keyboard scrolling
  items.forEach((text) => list.append(el('li', '', text)));
  return list;
};

/** Native <dialog>: focus trap, Escape and top layer come with it. Later failures join the open one. */
function showDialog(type: 'error' | 'warning', msg: string, { title, file, hint, items }: NotifyDetails): void {
  let dialog = document.querySelector<HTMLDialogElement>('dialog.sf-dlg:not(.sf-dlg-ask)');

  if (!dialog) {
    const created = document.createElement('dialog');
    created.className = 'sf-dlg';
    created.setAttribute('aria-labelledby', 'sf-dlg-name');

    const icon = document.createElement('img');
    icon.src = `/images/sf-icons/${type === 'error' ? 'error' : 'info'}.svg`;
    icon.alt = '';

    const name = el('h2', 'sf-dlg-name', title ?? (type === 'error' ? t('Something went wrong') : t('Please check')));
    name.id = 'sf-dlg-name';

    const ok = el('button', 'btn btn-primary sf-dlg-ok', t('Got it')) as HTMLButtonElement;
    ok.type = 'button';
    ok.autofocus = true;
    ok.onclick = () => created.close();
    created.onclose = () => created.remove();

    created.append(icon, name, el('div', 'sf-dlg-list'), ok);
    document.body.append(created);
    created.showModal();
    dialog = created;
  }

  const item = el('div', 'sf-dlg-msg');
  if (file) item.append(el('strong', 'sf-dlg-file', file));
  item.append(el('p', '', msg));
  if (hint) item.append(el('p', 'sf-dlg-hint', hint));
  if (items?.length) item.append(bullets(items));

  const list = dialog.querySelector('.sf-dlg-list')!;
  if (![...list.children].some((child) => child.textContent === item.textContent)) list.append(item);
}

/** Yes/No question. Escape counts as No, and focus starts there. */
export function askYesNo(title: string, msg: string, items: string[] = []): Promise<boolean> {
  if (typeof HTMLDialogElement === 'undefined') return Promise.resolve(window.confirm(`${title}
${msg}`));

  return new Promise((resolve) => {
    const dialog = document.createElement('dialog');
    dialog.className = 'sf-dlg sf-dlg-ask';
    dialog.setAttribute('aria-labelledby', 'sf-ask-name');

    const icon = document.createElement('img');
    icon.src = '/images/sf-icons/help.svg';
    icon.alt = '';
    const name = el('h2', 'sf-dlg-name', title);
    name.id = 'sf-ask-name';

    const button = (value: string, className: string, text: string) => {
      const node = el('button', className, text) as HTMLButtonElement;
      node.type = 'button';
      node.onclick = () => dialog.close(value);
      return node;
    };
    const no = button('no', 'btn sf-dlg-no', t('No'));
    no.autofocus = true;
    const actions = el('div', 'sf-dlg-actions');
    actions.append(no, button('yes', 'btn btn-primary sf-dlg-ok', t('Yes')));

    dialog.onclose = () => {
      dialog.remove();
      resolve(dialog.returnValue === 'yes');
    };
    dialog.append(icon, name, el('p', 'sf-dlg-msg', msg));
    if (items.length) dialog.append(bullets(items));
    dialog.append(actions);
    document.body.append(dialog);
    dialog.showModal();
  });
}

export function notify(type: ToastType, msg: string, details: NotifyDetails = {}): void {
  if ((type === 'error' || type === 'warning') && typeof HTMLDialogElement !== 'undefined') {
    showDialog(type, msg, details);
    return;
  }

  if (typeof Lobibox !== 'undefined' && Lobibox?.notify) {
    Lobibox.notify(type, {
      msg,
      size: 'mini',
      rounded: true,
      position: 'top right',
      icon: ICONS[type],
      pauseDelayOnHover: true,
      // Reached for errors only without <dialog> support; they stay until dismissed.
      delay: type === 'error' ? false : 3000,
    });
    return;
  }

  if (type === 'error') console.error(`[toast] ${msg}`);
  else console.info(`[toast] ${msg}`);
}
