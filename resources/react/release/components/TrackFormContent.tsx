import React, { useEffect, useState } from 'react';
import { TrackFullAudioUpload } from './TrackFullAudioUpload';
import { TrackTrimmedAudioUpload } from './TrackTrimmedAudioUpload';
import { TrackCredits } from './TrackCredits';
import { ArtistCredits } from './ArtistCredits';
import { TrackLyricsFields } from './TrackLyricsFields';
import { FormGroup, Input, Select } from '../../shared/components/ui';
import { assetLabel } from './AssetCards';
import { useBootstrap } from '../../shared/context/BootstrapContext';
import { fetchSubgenres } from '../../shared/api/commonApi';
import type { Scope, SubgenreOption } from '../../shared/types/common';
import type { ReleaseType, Track } from '../types/release';
import { t } from '../../shared/lib/i18n';

interface TrackFormContentProps {
    type: ReleaseType;
    track: Track;
    index: number;
    set: (updates: Partial<Track>) => void;
    err: (field: string) => string | undefined;
    scopedErrors: (prefix: string) => Record<string, string[]>;
    /** Single releases only: release-level fields shown among the track's own. */
    singleFields?: { version: React.ReactNode; ipl: React.ReactNode; label: React.ReactNode };
    /** Which route group the split-sheet listing hits: 'customer' or 'admin'. */
    scope?: Scope;
    /**
     * Admin scope only: the customer the release belongs to, so the sheets shown
     * are theirs and not the staff member's. Null in customer scope.
     */
    profileId?: number | null;
    /** The wizard shows uploads and the rest on separate steps; omitted shows both. */
    part?: 'assets' | 'details';
}

export const TrackFormContent: React.FC<TrackFormContentProps> = ({
    type,
    track,
    index,
    set,
    err,
    scopedErrors,
    singleFields,
    scope = 'customer',
    profileId = null,
    part,
}) => {

    const { genres, languages } = useBootstrap();
    const [subgenres, setSubgenres] = useState<SubgenreOption[]>([]);
    const [subgenreLoading, setSubgenreLoading] = useState(false);

    useEffect(() => {
        if (track.genre == null) {
            setSubgenres([]);
            return;
        }
        setSubgenreLoading(true);
        fetchSubgenres(track.genre, track.subgenre).then(setSubgenres).catch(() => setSubgenres([])).finally(() => setSubgenreLoading(false));
    }, [track.genre, track.subgenre]);

    return (
        <>
            <div className="row g-3">
                {part !== 'details' && (<>
                <div className="col-12 col-md-6">
                    <TrackFullAudioUpload rich={part === 'assets'} track={track} onChange={set} error={err('fullAudio')} />
                </div>
                <div className="col-12 col-md-6">
                    <TrackTrimmedAudioUpload rich={part === 'assets'} track={track} onChange={set} error={err('trimmedAudio')} />
                </div>
                </>)}
                {part !== 'assets' && (<>
                <div className="col-12">
                    <FormGroup label={assetLabel('document', type === 'single' ? t('Single Title') : t('Track Title'))} required error={err('title')}>
                        <Input
                            value={track.title}
                            error={Boolean(err('title'))}
                            onChange={(e) => set({ title: e.target.value })}
                            placeholder={t('e.g. Midnight Memories')}
                        />
                    </FormGroup>
                </div>
                <div className="col-12">
                    <FormGroup label={assetLabel('publishing', t('Title Language'))} required error={err('titlelang')}>
                        <Select value={track.titlelang} onChange={(e) => set({ titlelang: e.target.value })}>
                            {languages.map((l) => (
                                <option key={l.code} value={l.code}>
                                    {l.name}
                                </option>
                            ))}
                        </Select>
                    </FormGroup>
                </div>
                <div className="col-12 col-md-6">
                    <FormGroup label={assetLabel('music', t('Genre'))} required error={err('genre')}>
                        <Select
                            value={track.genre ?? ''}
                            error={Boolean(err('genre'))}
                            onChange={(e) => set({ genre: e.target.value ? Number(e.target.value) : null, subgenre: null })}
                        >
                            <option value="">{t('Select genre')}</option>
                            {genres.map((g) => (
                                <option key={g.id} value={g.id}>
                                    {g.legacy ? t(':name (Legacy)', { name: g.name }) : g.name}
                                </option>
                            ))}
                        </Select>
                    </FormGroup>
                </div>
                <div className="col-12 col-md-6">
                    <FormGroup label={assetLabel('layers', t('Subgenre'))} required error={err('subgenre')}>
                        <Select
                            value={track.subgenre ?? ''}
                            error={Boolean(err('subgenre'))}
                            disabled={track.genre == null || subgenreLoading}
                            onChange={(e) => set({ subgenre: e.target.value ? Number(e.target.value) : null })}
                        >
                            <option value="">{track.genre == null ? t('Choose a genre first') : subgenreLoading ? t('Loading...') : t('Select subgenre')}</option>
                            {subgenres.map((s) => (
                                <option key={s.id} value={s.id}>
                                    {s.legacy ? t(':name (Legacy)', { name: s.name }) : s.name}
                                </option>
                            ))}
                        </Select>
                    </FormGroup>
                </div>

                {singleFields && <div className="col-12 col-md-6">{singleFields.version}</div>}

                <div className={singleFields ? 'col-12 col-md-6' : 'col-12'}>
                    <FormGroup label={assetLabel('catalog', 'ISRC')} error={err('isrc')} helpText={t('Leave blank to have one assigned.')}>
                        <Input value={track.isrc} onChange={(e) => set({ isrc: e.target.value })} />
                    </FormGroup>
                </div>

                {singleFields && (<>
                    {singleFields.ipl && <div className="col-12">{singleFields.ipl}</div>}
                </>)}
                <div className="col-12"><ArtistCredits track={track} onChange={set} /></div>
                {singleFields && <div className="col-12">{singleFields.label}</div>}

                <TrackLyricsFields track={track} onChange={set} err={err} />
                </>)}
            </div>

            {part !== 'assets' && <TrackCredits track={track} index={index} onChange={set} scopedErrors={scopedErrors} scope={scope} profileId={profileId} />}
        </>
    );
};