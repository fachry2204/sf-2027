/** Primary/featured artist shared by the release and publishing wizards. */
export interface Artist {
  id: string;
  name: string;
  social: string;
  spotify: string;
}

export const createEmptyArtist = (): Artist => ({
  id: Math.random().toString(36).substring(2, 11),
  name: '',
  social: '',
  spotify: '',
});
