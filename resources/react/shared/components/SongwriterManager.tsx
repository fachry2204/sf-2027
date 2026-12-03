import React, { useEffect } from 'react';
import { AlertCircle, CheckCircle2, Lock, Plus } from 'lucide-react';
import type { Source, CurrentUser, RoleOption, Songwriter, SongwriterRole } from '../types/common';
import { SongwriterRow } from './SongwriterRow';
import { t } from '../lib/i18n';

export interface SongwriterManagerProps {
  source: Source;
  songwriters: Songwriter[];
  onChange: (songwriters: Songwriter[]) => void;
  roleOptions: RoleOption[];

  /** Role assigned to newly added rows. */
  defaultRole?: SongwriterRole;

  /** Composer-only applies when the user is writing this list themselves. */
  instrumental?: boolean;

  // Seeds and locks row 0. Null while bootstrap is still loading.
  currentUser: CurrentUser | null;

  // Require the first songwriter to be the account owner
  requireOwnerFirst?: boolean;

  // Per-row server errors, keyed `${index}.${field}`.
  errors?: Record<string, string[]>;
}

/**
 * The server tolerates 0.01% of float drift. Matching it means the client never
 * blocks a submission the server would accept, or accepts one it would reject.
 */
export const SHARE_TOLERANCE = 0.01;

export function totalShare(songwriters: Songwriter[]): number {
  return songwriters.reduce((sum, s) => sum + (Number(s.share) || 0), 0);
}

export function isShareValid(songwriters: Songwriter[]): boolean {
  return Math.abs(totalShare(songwriters) - 100) < SHARE_TOLERANCE;
}

export interface RosterOptions {
  /** Actual track instrumentality — drives the lyricist + composer presence rule. */
  instrumental: boolean;
  /** Enforce composer-only per-row and require a composer (false for a sheet used as-is). */
  enforceComposerRoles?: boolean;
}

/**
 * List problems the server rejects on submit: 0% shares, duplicate names or
 * emails (case-insensitive), non-composers on an instrumental track, and a
 * roster whose roles are musically incomplete (composer-missing on instrumental,
 * or lyricist+composer missing on a non-instrumental).
 */
export function rosterIssues(
  songwriters: Songwriter[],
  opts: RosterOptions | boolean = false,
): string[] {
  const { instrumental, enforceComposerRoles } = typeof opts === 'boolean'
    ? { instrumental: opts, enforceComposerRoles: opts }
    : { instrumental: opts.instrumental, enforceComposerRoles: opts.enforceComposerRoles ?? opts.instrumental };

  const issues = new Set<string>();
  const names = new Set<string>();
  const emails = new Set<string>();

  const roles = songwriters.map((s) => s.role);
  if (instrumental) {
    if (enforceComposerRoles && !(roles.includes('composer') || roles.includes('author_composer'))) {
      issues.add(t('An instrumental track needs at least one composer.'));
    }
  } else if (!(roles.includes('author_composer') || (roles.includes('author') && roles.includes('composer')))) {
    issues.add(t('A non-instrumental track needs both a lyricist and a composer, or one songwriter with both roles.'));
  }

  songwriters.forEach((s) => {
    if (!(Number(s.share) > 0)) issues.add(t('Every songwriter needs a share above 0%.'));
    if (enforceComposerRoles && s.role !== 'composer') issues.add(t('An instrumental track can only have composers.'));

    const name = (s.name ?? '').trim().toLowerCase();
    if (name && names.has(name)) issues.add(t('Each songwriter can be listed only once.'));
    names.add(name);

    const email = (s.email ?? '').trim().toLowerCase();
    if (email && emails.has(email)) issues.add(t('Each songwriter email can be listed only once.'));
    emails.add(email);
  });

  return [...issues];
}

/** The owner's publisher is fixed; StorePublishingRequest overwrites it server-side too. */
export const OWNER_PUBLISHER = 'Soundfresh';

/** Row 0 must equal the account owner or StorePublishingRequest::after() rejects the submission. */
export function seedOwnerRow(user: CurrentUser, role: SongwriterRole = 'author'): Songwriter {
  return {
    name: user.full_name,
    role,
    share: 0,
    email: user.email,
    ktp_num: user.ktp_num,
    phone: user.phone,
    publisher: OWNER_PUBLISHER,
    lmk: '',
  };
}

export const SongwriterManager: React.FC<SongwriterManagerProps> = ({
  source,
  songwriters,
  onChange,
  roleOptions,
  currentUser,
  requireOwnerFirst = true,
  errors = {},
  defaultRole = 'author',
  instrumental = false,
}) => {
  const total = totalShare(songwriters);
  const valid = isShareValid(songwriters);
  const canReorder = !requireOwnerFirst;
  const accountOwnerEmail = !requireOwnerFirst ? currentUser?.email : undefined;
  const isAccountHolderRow = (songwriter: Songwriter) => canReorder ? songwriter.email === accountOwnerEmail : undefined;
  const requestOwnerEmail = source === 'publishing' ? currentUser?.email.trim().toLowerCase() : undefined;
  const isRequestOwner = (songwriter: Songwriter) =>
    !!requestOwnerEmail && (songwriter.email ?? '').trim().toLowerCase() === requestOwnerEmail;

  const emptyRow = (): Songwriter => {
    return {
      name: '',
      role: defaultRole,
      share: 100,
      email: '',
      ktp_num: '',
      phone: '',
      publisher: '',
      lmk: '',
    };
  };

  const move = (index: number, dir: -1 | 1) => {
    if (!canReorder) return;
    const next = [...songwriters];
    const target = index + dir;
    if (target < 0 || target >= next.length) return;
    [next[index], next[target]] = [next[target], next[index]];
    onChange(next);
  };

  const add = () => {
    // Row 0 is the owner; seed it before anything else can take that slot.
    if (songwriters.length === 0 && currentUser && requireOwnerFirst) {
      onChange([seedOwnerRow(currentUser, defaultRole), emptyRow()]);
      return;
    }
    onChange([...songwriters, emptyRow()]);
  };

  // Publishing enforces owner-first: if the roster does not already include the
  // account holder (e.g. a ready sheet without them), prepend them so row 0
  // satisfies StorePublishingRequest::after(). Gated on requireOwnerFirst so the
  // release wizard is unaffected.
  useEffect(() => {
    if (!requireOwnerFirst || !currentUser) return;
    const hasOwner = songwriters.some((s) => (s.email ?? '').trim().toLowerCase() === requestOwnerEmail);
    if (!hasOwner) {
      onChange([seedOwnerRow(currentUser, defaultRole), ...songwriters]);
    }
  }, [requireOwnerFirst, currentUser, songwriters, onChange, defaultRole, requestOwnerEmail]);

  // The request owner's contact fields come from the profile and are locked in the
  // UI. Rows loaded from a track or sheet may carry a stale name, phone or
  // publisher; normalize them so "You" always shows the account's data and the
  // submitted payload carries it. PublishingRequest overwrites these server-side too.
  useEffect(() => {
    if (!requestOwnerEmail || !currentUser) return;

    const needsSync = songwriters.some((s) => isRequestOwner(s) && (
      (s.name ?? '') !== currentUser.full_name ||
      (s.email ?? '') !== currentUser.email ||
      (s.phone ?? '') !== (currentUser.phone ?? '') ||
      (s.publisher ?? '') !== OWNER_PUBLISHER
    ));
    if (!needsSync) return;

    onChange(songwriters.map((s) => (isRequestOwner(s) ? {
      ...s,
      name: currentUser.full_name,
      email: currentUser.email,
      phone: currentUser.phone ?? '',
      publisher: OWNER_PUBLISHER,
    } : s)));
  }, [requestOwnerEmail, currentUser, songwriters, onChange]);

  // A row whose role is not among the offered options (e.g. an 'author' row
  // once the track is marked instrumental and only 'composer' is offered) leaves
  // the <select> showing an option it does not hold, and picking that option
  // fires no change. Move such rows onto the default role.
  useEffect(() => {
    if (roleOptions.length === 0) return;
    const allowed = new Set(roleOptions.map((r) => r.id));
    if (!allowed.has(defaultRole) || songwriters.every((s) => allowed.has(s.role))) return;
    onChange(songwriters.map((s) => (allowed.has(s.role) ? s : { ...s, role: defaultRole })));
  }, [roleOptions, songwriters, onChange, defaultRole]);

  return (
    <>
      <div className="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3">
        <div
          className={`p-3 rounded flex-fill d-flex align-items-center justify-content-between border ${valid
            ? 'bg-success bg-opacity-10 border-success text-success'
            : 'bg-danger bg-opacity-10 border-danger text-danger'
            }`}
        >
          <div className="d-flex align-items-center gap-2 fw-bold small">
            {valid ? <CheckCircle2 size={18} /> : <AlertCircle size={18} />}
            {valid
              ? t('Splits equal 100% — ready for registration')
              : t('Splits currently equal :total% — must equal exactly 100%', { total: Number(total.toFixed(2)) })}
          </div>
          <div className={`badge px-2 py-1 ${valid ? 'bg-success' : 'bg-danger'} text-white`}>
            {Number(total.toFixed(2))}%
          </div>
        </div>
        <button
          type="button"
          onClick={add}
          className="btn btn-primary btn-sm d-flex align-items-center gap-2 rounded-pill text-nowrap fw-bold"
        >
          <Plus size={14} /> {t('Add')}
        </button>
      </div>

      {rosterIssues(songwriters, instrumental).length > 0 && (
        <ul className="text-danger small mb-0 ps-3">
          {rosterIssues(songwriters, instrumental).map((issue) => <li key={issue}>{issue}</li>)}
        </ul>
      )}

      {songwriters.length === 0 ? (
        <p className="text-center py-4 text-muted border rounded mb-0" style={{ borderStyle: 'dashed' }}>
          {t('No songwriters added yet.')}
        </p>
      ) : (
        <div className="d-flex flex-column gap-4">
          {songwriters.map((songwriter, index) => {
            const isOwner = requireOwnerFirst && isRequestOwner(songwriter);

            return (
              <SongwriterRow
                key={index}
                songwriter={songwriter}
                index={index}
                isOwner={isOwner}
                isAccountHolder={isAccountHolderRow(songwriter)}
                lockPublisher={isRequestOwner(songwriter)}
                isPartialRequired={source === 'release'}
                roleOptions={roleOptions}
                onMoveUp={canReorder ? () => move(index, -1) : undefined}
                onMoveDown={canReorder ? () => move(index, 1) : undefined}
                canMoveUp={index > 0}
                canMoveDown={index < songwriters.length - 1}

                onUpdate={(patch) =>
                  onChange(songwriters.map((s, i) => (i === index ? { ...s, ...patch } : s)))
                }
                onRemove={() =>
                  !isOwner && onChange(songwriters.filter((_, i) => i !== index))
                }
                errorFor={(field) => errors[`${index}.${field}`]?.[0]}
              />
            );
          })}

        </div>
      )}

    </>
  );
};
