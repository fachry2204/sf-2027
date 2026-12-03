/**
 * Client mirror of Laravel's `url` rule, narrowed to http(s): the only links
 * these forms collect are web pages.
 */
/** Canonical link prefixes enforced on artist social / Spotify links (mirrors the server's requires). */
export const INSTAGRAM_LINK_PREFIXES = ['https://instagram.com', 'https://www.instagram.com'];
export const SPOTIFY_LINK_PREFIX = 'https://open.spotify.com/';

export function isValidUrl(value: string): boolean {
  try {
    const url = new URL(value.trim());
    return (url.protocol === 'http:' || url.protocol === 'https:') && url.hostname.includes('.');
  } catch {
    return false;
  }
}

export function isValidInstagramUrl(value: string): boolean {
  const trimmed = value.trim();
  return INSTAGRAM_LINK_PREFIXES.some((prefix) => trimmed.startsWith(prefix)) && isValidUrl(trimmed);
}
