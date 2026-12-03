import React, { useEffect, useMemo, useRef, useState } from 'react';
import { ChevronDown, Search } from 'lucide-react';
import { t } from '../lib/i18n';

export interface SearchablePickerProps<T> {
  /** Items to pick from. Parent owns fetching (reuses the existing cached APIs). */
  items: T[];
  /** Show the loading spinner in the dropdown panel. */
  loading?: boolean;
  /** Stable identity for React keys. */
  getKey: (item: T) => string | number;
  /**
   * Text shown in the closed trigger when an item is selected.
   * ALSO the primary search surface — always included when filtering.
   */
  getLabel: (item: T) => string;
  /** Full row content — parent keeps lock/editable badges, cover art, etc. */
  renderOption: (item: T) => React.ReactNode;
  /** Currently selected item, or null. Controlled. */
  value: T | null;
  /** Called with the clicked item; skipped when isDisabled(item). */
  onSelect: (item: T) => void;
  /** Rows failing this are shown but not clickable (existing isSelectable/isEditable logic). */
  isDisabled?: (item: T) => boolean;
  /**
   * EXTRA search surface beyond getLabel, e.g. ISRC for tracks, reference/ISWC
   * for split sheets. Concatenated with getLabel and matched case-insensitively
   * ("contains"). Independent of getLabel: the trigger only ever shows getLabel.
   */
  getSearchText?: (item: T) => string;
  /**
   * Called (debounced by the caller) as the user types, when the full list lives
   * on the server rather than in `items` — e.g. the admin customer picker, whose
   * table is too large to ship whole.
   *
   * When set, local filtering is skipped and `items` is rendered as given, so the
   * parent's fetch stays authoritative. Omit it for client-side-only filtering;
   * every existing call site does, and behaves exactly as before.
   */
  onSearchChange?: (query: string) => void;
  placeholder?: string;
  searchPlaceholder?: string;
  emptyMessage?: string;
  openUp?: boolean;
}

/**
 * Select2-like dropdown picker.
 *
 * Closed it is a single compact trigger; opening renders an absolutely-positioned
 * panel with a search input pinned on top and a scrollable list. Consumes no
 * inline vertical space while closed.
 *
 * Generic by contract: consumers provide `getLabel` (what the trigger shows and
 * the always-searched text) and optional `getSearchText` (extra searchable
 * fields per item type — e.g. tracks search title+ISRC, split sheets search
 * title+reference+ISWC). Matching is a case-insensitive substring over
 * getLabel + getSearchText; no per-type logic lives inside this component.
 *
 * Keyboard: Enter/ArrowDown opens when closed; ↑/↓ move the highlight; Enter
 * picks; Esc closes. Click-outside closes.
 */
export const SearchablePicker = <T,>({
  items,
  loading = false,
  getKey,
  getLabel,
  renderOption,
  value,
  onSelect,
  isDisabled,
  getSearchText,
  onSearchChange,
  placeholder = t('Select…'),
  searchPlaceholder = t('Search…'),
  emptyMessage = t('No matches.'),
  openUp = false,
}: SearchablePickerProps<T>) => {
  const [open, setOpen] = useState(false);
  const [query, setQuery] = useState('');
  const [highlight, setHighlight] = useState(0);
  const rootRef = useRef<HTMLDivElement>(null);

  // Click-outside closes the panel.
  useEffect(() => {
    if (!open) return;
    const onDocClick = (e: MouseEvent) => {
      if (rootRef.current && !rootRef.current.contains(e.target as Node)) setOpen(false);
    };
    document.addEventListener('mousedown', onDocClick);
    return () => document.removeEventListener('mousedown', onDocClick);
  }, [open]);

  // Reset the search box and highlight whenever the panel opens.
  useEffect(() => {
    if (open) {
      setQuery('');
      setHighlight(0);
    }
  }, [open]);

  const filtered = useMemo(() => {
    // Server-backed search: the parent already narrowed `items` for this query,
    // so filtering again here would hide rows the server deliberately returned.
    if (onSearchChange) return items;

    const q = query.trim().toLowerCase();
    if (!q) return items;
    return items.filter((item) => {
      const hay = `${getLabel(item)} ${getSearchText ? getSearchText(item) : ''}`.toLowerCase();
      return hay.includes(q);
    });
  }, [items, query, getLabel, getSearchText, onSearchChange]);

  const selectedKey = value ? getKey(value) : null;

  // Disabled rows are skipped by keyboard navigation so Enter always lands on
  // an enabled row. The highlight clamps to the last ENABLED row, not the raw
  // list length.
  const enabledCount = filtered.filter((item) => !isDisabled?.(item)).length;
  const enabledHighlight = Math.min(highlight, enabledCount - 1);

  const moveHighlight = (delta: -1 | 1) => {
    if (enabledCount === 0) return;
    let i = enabledHighlight;
    for (let step = 0; step < filtered.length; step++) {
      i = (i + delta + filtered.length) % filtered.length;
      if (!isDisabled?.(filtered[i])) {
        setHighlight(i);
        return;
      }
    }
  };

  const choose = (item: T) => {
    if (isDisabled?.(item)) return;
    onSelect(item);
    setOpen(false);
  };

  const onKeyDown = (e: React.KeyboardEvent) => {
    if (!open) {
      if (e.key === 'Enter' || e.key === 'ArrowDown') {
        e.preventDefault();
        setOpen(true);
      }
      return;
    }
    if (e.key === 'Escape') {
      setOpen(false);
    } else if (e.key === 'ArrowDown') {
      e.preventDefault();
      moveHighlight(1);
    } else if (e.key === 'ArrowUp') {
      e.preventDefault();
      moveHighlight(-1);
    } else if (e.key === 'Enter') {
      e.preventDefault();
      const item = filtered[enabledHighlight];
      if (item && !isDisabled?.(item)) choose(item);
    }
  };

  return (
    <div ref={rootRef} className="position-relative mb-3">
      {/* Closed trigger */}
      <button
        type="button"
        onClick={() => setOpen((o) => !o)}
        onKeyDown={onKeyDown}
        aria-haspopup="listbox"
        aria-expanded={open}
        className="form-control d-flex align-items-center justify-content-between text-start"
        style={{ cursor: 'pointer' }}
      >
        <span
          className={value ? '' : 'text-muted'}
          style={{ overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}
        >
          {value ? getLabel(value) : placeholder}
        </span>
        <ChevronDown size={16} className="text-secondary flex-shrink-0 ms-2" />
      </button>

      {open && (
        <div
          className={`position-absolute start-0 end-0 card card-body border rounded shadow-lg ${openUp ? 'bottom-100 mb-1' : 'top-100 mt-1'}`}
          style={{ zIndex: 1060 }} // above Bootstrap modal (1050) when used inside one
        >
          <div className="p-2 border-bottom">
            <div className="position-relative">
              <Search size={14} className="position-absolute text-secondary" style={{ top: 8, left: 10 }} />
              <input
                autoFocus
                type="search"
                value={query}
                onChange={(e) => {
                  setQuery(e.target.value);
                  setHighlight(0);
                  onSearchChange?.(e.target.value);
                }}
                placeholder={searchPlaceholder}
                className="form-control form-control-sm ps-4"
              />
            </div>
          </div>

          <div style={{ maxHeight: 280, overflowY: 'auto' }}>
            {loading ? (
              <div className="d-flex align-items-center gap-2 text-muted p-3">
                <span className="spinner-border spinner-border-sm" role="status" aria-hidden="true" />
                <span className="small">{t('Loading…')}</span>
              </div>
            ) : filtered.length === 0 ? (
              <p className="text-muted small fst-italic p-3 mb-0">{emptyMessage}</p>
            ) : (
              filtered.map((item, i) => (
                <div
                  key={getKey(item)}
                  role="option"
                  aria-selected={getKey(item) === selectedKey}
                  onMouseEnter={() => setHighlight(i)}
                  onClick={() => choose(item)}
                  className={`px-2 py-2 ${i === enabledHighlight ? 'bg-primary bg-opacity-10' : ''} ${isDisabled?.(item) ? 'opacity-50' : ''
                    }`}
                  style={isDisabled?.(item) ? { cursor: 'not-allowed' } : { cursor: 'pointer' }}
                >
                  {renderOption(item)}
                </div>
              ))
            )}
          </div>
        </div>
      )}
    </div>
  );
};
