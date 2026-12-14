import React, { createContext, useContext } from 'react';
import type {
  Capabilities, CurrentUser, LanguageOption, Option, ProfileOption, RoleOption, Scope,
} from '../types/common';
import { EMPTY_CAPABILITIES } from '../types/common';

/**
 * Server-provided, read-only data shared by every step of a wizard.
 *
 * Deliberately scoped to data that never changes after load. Form state stays in
 * local useState — putting an editable form in context re-renders every consumer
 * on each keystroke.
 *
 * It exists because SongwriterManager sits at the bottom of the tree and needs
 * currentUser, roleOptions and capabilities; threading those through
 * Wizard -> Step -> Source -> Manager on every path is where prop drilling stops
 * being harmless.
 */
export interface BootstrapValue {
  scope: Scope;
  capabilities: Capabilities;
  currentUser: CurrentUser | null;
  genres: Option[];
  languages: LanguageOption[];
  songwriterRoles: RoleOption[];
  /** Tracks the user already holds in another publishing request. Empty outside publishing. */
  requestedTrackIds: number[];
  /**
   * Admin scope only; empty for customers. A first page — the picker queries
   * session.v2.admin.profiles as the user types rather than shipping the whole
   * customer table on every load.
   */
  profiles: ProfileOption[];
  /** Aggregator names from Settings; empty unless the user may assign one. */
  aggregators?: string[];
  /** True while the initial fetch is in flight. */
  loading: boolean;
  /** Set when bootstrap failed; the wizard still renders, with empty selects. */
  error: string | null;
}

const FALLBACK: BootstrapValue = {
  scope: 'customer',
  capabilities: EMPTY_CAPABILITIES,
  currentUser: null,
  genres: [],
  languages: [],
  songwriterRoles: [],
  requestedTrackIds: [],
  profiles: [],
  loading: false,
  error: null,
};

const BootstrapContext = createContext<BootstrapValue>(FALLBACK);

export const BootstrapProvider = ({
  value,
  children,
}: {
  value: BootstrapValue;
  children: React.ReactNode;
}) => <BootstrapContext.Provider value={value}>{children}</BootstrapContext.Provider>;

export const useBootstrap = (): BootstrapValue => useContext(BootstrapContext);
