<?php

namespace App\V2\Domains\Publishing\Services;

use App\Models\User\User;
use App\V2\Domains\Publishing\Models\PublishingTrack;

/**
 * Shapes a PublishingTrack as the TrackSummary DTO the Step 1 picker consumes.
 *
 * A deliberate second implementation rather than a shared serializer: the
 * aggregator's TrackService::serialize() also feeds AddTrackModal in the release
 * wizard, and this change must not alter what that screen receives. The
 * duplication is the price of the boundary.
 */
class PublishingTrackPresenter
{
    public function __construct(private readonly SplitSheetPresenter $sheets)
    {
    }

    public function present(PublishingTrack $record, User $user): array
    {
        return [
            'kind' => 'publishing_track',
            'id' => (int) $record->id,
            'title' => $record->title,
            'performer' => $record->performer(),
            'genre' => $record->genre === null ? null : (int) $record->genre,
            'language' => $record->language,
            'isrc' => $record->isrc,
            'iswc' => $record->iswc,
            'instrumental' => (bool) $record->instrumental,
            'duration_minute' => intdiv((int) $record->duration, 60),
            'duration_second' => (int) $record->duration % 60,
            'sample' => $record->sample,
            'songwriters' => $record->splitSheet
                ? $record->splitSheet->members->map(fn ($m) => [
                    'name' => $m->name,
                    'role' => $m->role,
                    'share' => (float) $m->share,
                ])->values()->all()
                : [],
            'isInContract' => false,
            'contractDetails' => null,
            'splitSheet' => $record->splitSheet
                ? $this->sheets->present($record->splitSheet, $user)
                : null,
            // A described recording has no artwork; the picker renders a placeholder.
            'coverUrl' => null,
        ];
    }
}
