/**
 * UI translation for the v2 React islands.
 *
 * Framework-free on purpose — no React import, no context, no hooks — so a
 * future React or Vue frontend can reuse it (or load the same catalog with
 * laravel-vue-i18n / vue-i18n).
 *
 * Keys are the English source text. resources/lang/id.json is the single
 * catalog shared with Blade and PHP (__()). English needs no catalog — a miss
 * returns the key itself — except for context keys ("Release|step"), which
 * resources/lang/en.json maps back to plain English.
 *
 * The server decides the language (SetLocale middleware, "locale" cookie) and
 * writes it to <html lang>. Switching reloads the page, so it is read once.
 */
import enCatalog from '../../../lang/en.json';
import idCatalog from '../../../lang/id.json';

export type Locale = 'en' | 'id';

type Replacements = Record<string, string | number>;

const catalogs: Record<Locale, Record<string, string>> = { en: enCatalog, id: idCatalog };

const current: Locale = document.documentElement.lang.toLowerCase().startsWith('id') ? 'id' : 'en';

export function locale(): Locale {
  return current;
}

/** BCP 47 tag for Intl and toLocale* calls. */
export function intlLocale(): string {
  return current === 'id' ? 'id-ID' : 'en-US';
}

export type Slot = { slot: string };

/**
 * Splits a translated line at its remaining :placeholders, so a caller can fill
 * them with markup (e.g. <strong>) while the sentence stays one key that each
 * language may order freely. Text parts are plain strings — render them as
 * text, never as HTML.
 */
export function slots(line: string): (string | Slot)[] {
  return line
    .split(/(:[A-Za-z_][A-Za-z0-9_]*)/)
    .filter((part) => part !== '')
    .map((part) => (part.startsWith(':') ? { slot: part.slice(1) } : part));
}

export function t(key: string, replace: Replacements = {}): string {
  let line = catalogs[current][key];

  // Same fallback chain as Laravel: active locale → en.json → the key itself.
  if (line === undefined && current !== 'en') {
    if (import.meta.env.DEV) console.warn(`[i18n] missing "${current}" translation: ${key}`);
    line = catalogs.en[key];
  }

  if (line === undefined && import.meta.env.DEV && key.includes('|')) {
    console.warn(`[i18n] context key missing from en.json: ${key}`);
  }

  line ??= key;

  // One pass, like Laravel's strtr: inserted values are never re-scanned for
  // placeholders, and a function replacement keeps "$&" / "$'" in user text literal.
  return line.replace(/:([A-Za-z_][A-Za-z0-9_]*)/g, (match, name: string) =>
    Object.hasOwn(replace, name) ? String(replace[name]) : match,
  );
}
