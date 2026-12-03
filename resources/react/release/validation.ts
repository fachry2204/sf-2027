import { isShareValid } from '../shared/components/SongwriterManager';
import { requiresIpl, type ReleaseData, type Track } from './types/release';
import { t } from '../shared/lib/i18n';
import { isValidInstagramUrl, SPOTIFY_LINK_PREFIX, isValidUrl } from '../shared/lib/url';

/**
 * Client-side validation, in two tiers mirroring the server.
 *
 * The server does NOT validate on save: ReleasesController::store/update take a
 * bare Request, and TrackRequest / AlbumRequest run at SUBMIT against what was
 * persisted (ReleaseService.php:383-394). Mirroring that split is what lets
 * "Save Draft" work on a half-filled form while "Submit" still catches
 * everything.
 *
 * Validating only at submit here would mean the client silently accepts data the
 * server later rejects; validating everything at save would make drafts useless.
 */

export interface ValidationIssue {
  /** Laravel-style key so errors land on the same input as a server 422. */
  field: string;
  message: string;
  /** Track index, when the issue belongs to a track. */
  position?: number;
}

export interface ValidationResult {
  valid: boolean;
  issues: ValidationIssue[];
}

const ok = (): ValidationResult => ({ valid: true, issues: [] });

function result(issues: ValidationIssue[]): ValidationResult {
  return { valid: issues.length === 0, issues };
}

/* -------------------------------------------------------------------------- */
/* Draft — permissive                                                          */
/* -------------------------------------------------------------------------- */

/**
 * Artist links that are filled in but broken. ReleaseRequest applies `url` and
 * the canonical prefixes in both tiers, so a draft save with one is rejected too.
 */
function startsWithValid(link: string, prefix: string): boolean {
  return link.startsWith(prefix) && isValidUrl(link);
}

function linkIssues(release: ReleaseData): ValidationIssue[] {
  const issues: ValidationIssue[] = [];

  release.primaryartists.forEach((artist, i) => {
    const social = artist.social ?? '';
    const spotify = artist.spotify ?? '';
    if (social.trim() && !isValidInstagramUrl(social)) issues.push({ field: 'primaryartists', message: t('Primary artist :number social media link should start with https://instagram.com.', { number: i + 1 }) });
    if (spotify.trim() && !startsWithValid(spotify, SPOTIFY_LINK_PREFIX)) issues.push({ field: 'primaryartists', message: t('Primary artist :number Spotify link should start with https://open.spotify.com.', { number: i + 1 }) });
  });

  release.tracks.forEach((track, index) => {
    (['primaryartists', 'featuredartists'] as const).forEach((field) => {
      track[field].forEach((artist, i) => {
        const at = (message: string) => issues.push({ field, message, position: index });
        const social = artist.social ?? '';
        const spotify = artist.spotify ?? '';
        if (social.trim() && !isValidInstagramUrl(social)) at(t('Track :position artist :number social media link should start with https://instagram.com.', { position: index + 1, number: i + 1 }));
        if (spotify.trim() && !startsWithValid(spotify, SPOTIFY_LINK_PREFIX)) at(t('Track :position artist :number Spotify link should start with https://open.spotify.com.', { position: index + 1, number: i + 1 }));
      });
    });
  });

  return issues;
}

/**
 * Only what would corrupt stored state. Everything else waits for submit,
 * because a draft is explicitly allowed to be incomplete.
 */
export function validateDraft(release: ReleaseData): ValidationResult {
  const issues: ValidationIssue[] = [];

  // Validate release title if album
  if (release.type === 'album') {
    if (!release.title.trim()) {
      issues.push({ field: 'title', message: t('Give the release a title before saving.') });
    }
  }
  else if (release.type === 'single') {
    if (!release.tracks[0].title.trim()) {
      issues.push({ field: 'title', message: t('Give the release a title before saving.') });
    }
  }

  release.tracks.forEach((track, index) => {
    if (track.duration < 0 || !Number.isFinite(track.duration)) {
      issues.push({
        field: `tracks.${index}.duration`,
        message: t('Track :position has an invalid duration.', { position: index + 1 }),
        position: index,
      });
    }
  });

  issues.push(...linkIssues(release));

  return result(issues);
}

/* -------------------------------------------------------------------------- */
/* Submit — strict                                                             */
/* -------------------------------------------------------------------------- */

function validateTrack(track: Track, index: number): ValidationIssue[] {
  const issues: ValidationIssue[] = [];
  const at = (field: string, message: string) => {
    // Overwrite existing issue with the same field
    const existingIssue = issues.find((issue) => issue.field === `tracks.${index}.${field}`);
    if (existingIssue) {
      existingIssue.message = message;
    } else {
      issues.push({ field: `tracks.${index}.${field}`, message, position: index });
    }
  }

  if (!track.title.trim()) at('title', t('Track :position needs a title.', { position: index + 1 }));
  if (track.genre == null) at('genre', t('Track :position needs a genre.', { position: index + 1 }));
  if (track.subgenre == null) at('subgenre', t('Track :position needs a subgenre.', { position: index + 1 }));
  if (track.version == null) at('version', t('Track :position needs a version.', { position: index + 1 }));
  if (!track.titlelang) at('titlelang', t('Track :position needs a title language.', { position: index + 1 }));

  // lyrics and lyriclang are required_if:instrumental,0
  if (!track.instrumental) {
    if (!track.lyrics.trim()) at('lyrics', t('Track :position needs lyrics, or mark it instrumental.', { position: index + 1 }));
    if (!track.lyriclang) at('lyriclang', t('Track :position needs a lyrics language.', { position: index + 1 }));
    if (!track.explicit) at('explicit', t('Track :position needs an explicit rating.', { position: index + 1 }));
  }

  if (track.primaryartists.length === 0) {
    at('primaryartists', t('Track :position needs at least one primary artist.', { position: index + 1 }));
  }
  track.primaryartists.forEach((artist, i) => {
    if (!(artist.social ?? '').trim()) at(`primaryartists`, t('Track :position artist :number needs a social media link.', { position: index + 1, number: i + 1 }));
    if (!(artist.name ?? '').trim()) at(`primaryartists`, t('Track :position artist :number needs a name.', { position: index + 1, number: i + 1 }));
  });

  track.featuredartists.forEach((artist, i) => {
    if (!(artist.social ?? '').trim()) at(`featuredartists`, t('Track :position artist :number needs a social media link.', { position: index + 1, number: i + 1 }));
    if (!(artist.name ?? '').trim()) at(`featuredartists`, t('Track :position artist :number needs a name.', { position: index + 1, number: i + 1 }));
  });

  track.contributors.forEach((writer, i) => {
    if (!writer.role) at(`contributors`, t('Track :position contributor :number needs a role.', { position: index + 1, number: i + 1 }));
    if (!writer.name.trim()) at(`contributors`, t('Track :position contributor :number needs a name.', { position: index + 1, number: i + 1 }));
  });

  track.productions.forEach((writer, i) => {
    if (!writer.role) at(`productions`, t('Track :position production :number needs a role.', { position: index + 1, number: i + 1 }));
    if (!writer.name.trim()) at(`productions`, t('Track :position production :number needs a name.', { position: index + 1, number: i + 1 }));
  });

  // songwriters required|array|min:1, each with name and role
  if (track.songwriters.length === 0) {
    at('songwriters', t('Track :position needs at least one songwriter.', { position: index + 1 }));
  }

  // Shares only matter once more than one writer is claiming them.
  if (track.songwriters.length > 0 && !isShareValid(track.songwriters)) {
    at('songwriters', t('Track :position songwriter shares must total 100%.', { position: index + 1 }));
  }

  const seenNames = new Set<string>();
  const seenEmails = new Set<string>();

  track.songwriters.forEach((writer, i) => {
    if (!writer.role) at(`songwriters`, t('Track :position songwriter :number needs a role.', { position: index + 1, number: i + 1 }));
    if (!writer.name.trim()) at(`songwriters`, t('Track :position songwriter :number needs a name.', { position: index + 1, number: i + 1 }));

    if (track.instrumental && writer.role && writer.role !== 'composer') {
      issues.push({
        field: `tracks.${index}.songwriters.${i}.role`,
        message: t('Track :position songwriter :number must be a composer for an instrumental track.', { position: index + 1, number: i + 1 }),
        position: index,
      });
    }

    const name = writer.name.trim().toLowerCase();
    if (name && seenNames.has(name)) {
      issues.push({
        field: `tracks.${index}.songwriters.${i}.name`,
        message: t('Track :position has duplicate songwriter names.', { position: index + 1 }),
        position: index,
      });
    }
    seenNames.add(name);

    const email = (writer.email ?? '').trim().toLowerCase();
    if (email && seenEmails.has(email)) {
      issues.push({
        field: `tracks.${index}.songwriters.${i}.email`,
        message: t('Track :position has duplicate songwriter emails.', { position: index + 1 }),
        position: index,
      });
    }
    seenEmails.add(email);
  });

  // Roster roles must make musical sense (mirrors the server's submit tier):
  // an instrumental needs a composer; a non-instrumental needs a lyricist and
  // a composer, or one writer covering both roles.
  const hasAuthor = track.songwriters.some((w) => w.role === 'author');
  const hasComposer = track.songwriters.some((w) => w.role === 'composer');
  const hasBoth = track.songwriters.some((w) => w.role === 'author_composer');
  if (track.instrumental && !(hasComposer || hasBoth)) {
    issues.push({
      field: `tracks.${index}.songwriters`,
      message: t('An instrumental track needs at least one composer.'),
      position: index,
    });
  } else if (!track.instrumental && !(hasBoth || (hasAuthor && hasComposer))) {
    issues.push({
      field: `tracks.${index}.songwriters`,
      message: t('A non-instrumental track needs both a lyricist and a composer, or one songwriter with both roles.'),
      position: index,
    });
  }

  // Check for audio file (temp covers a freshly chunk-merged, pre-save upload).
  if (!track.trimmedAudio.temp && !track.trimmedAudio.url) {
    at('trimmedAudio', t('Track :position needs a trimmed audio file.', { position: index + 1 }));
  }

  if (!track.fullAudio.temp && !track.fullAudio.url) {
    at('fullAudio', t('Track :position needs a full audio file.', { position: index + 1 }));
  }

  return issues;
}

export function validateSubmit(release: ReleaseData): ValidationResult {
  const issues: ValidationIssue[] = [];

  if (!release.type) issues.push({ field: 'type', message: t('Choose a release type.') });
  if (!release.title.trim()) issues.push({ field: 'title', message: t('The release needs a title.') });
  if (release.genre == null) issues.push({ field: 'genre', message: t('The release needs a genre.') });
  if (release.subgenre == null) issues.push({ field: 'subgenre', message: t('The release needs a subgenre.') });
  if (release.version == null) issues.push({ field: 'version', message: t('The release needs a version.') });

  // Cover/IPL presence is checked client-side too, mirroring the submit tier.
  if (!release.cover.file && !release.cover.url) {
    issues.push({ field: 'cover', message: t('Cover art is required.') });
  }

  if (requiresIpl(release.version) && !release.ipl.file && !release.ipl.url) {
    issues.push({
      field: 'ipl',
      message: t('Music Usage License (IPL) is required for non-original versions.'),
    });
  }

  if (release.primaryartists.length === 0) {
    issues.push({ field: 'primaryartists', message: t('Add at least one primary artist.') });
  }
  issues.push(...linkIssues(release));

  if (!release.releaseon) {
    issues.push({ field: 'releaseon', message: t('Choose a release date.') });
  }
  if (release.released && !release.releaseddate) {
    issues.push({ field: 'releaseddate', message: t('Give the original release date.') });
  }

  if (release.tracks.length === 0) {
    issues.push({ field: 'tracks', message: t('Add at least one track.') });
  }

  // Validate each tracks except existing tracks
  release.tracks.forEach((track, index) => {
    if (!track.isExisting) {
      issues.push(...validateTrack(track, index));
    }
  });

  return result(issues);
}

export { ok };
