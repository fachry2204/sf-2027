<?php

namespace App\V2\Domains\Publishing\Services;

use App\Models\User\User;
use App\V2\Domains\Publishing\Models\SplitSheet;

/**
 * The SplitSheetSummary DTO, shared by SplitSheetService (the sheet listing) and
 * TrackService (the sheet embedded on a track).
 *
 * Never emits associatedTracks: a track embeds its sheet and a sheet lists its
 * tracks, so emitting both from here would recurse. SplitSheetService adds it.
 *
 * Holds no dependencies, which is what lets TrackService reuse it —
 * SplitSheetService already depends on TrackService.
 */
class SplitSheetPresenter
{
    public function present(SplitSheet $sheet, User $user): array
    {
        return [
            'id' => (int) $sheet->id,
            'title' => $sheet->title,
            'label' => $sheet->title,
            'isMember' => $this->isMember($sheet, $user),
            'selectable' => $this->isSelectable($sheet, $user),
            'editable' => $this->isEditable($sheet, $user),
            'reference' => $sheet->internal_number,
            'iswc' => $sheet->iswc ?? null,
            'state' => $sheet->state,
            'trackId' => $sheet->track_id,
            'locked' => (bool) $sheet->lock_reason,
            // What users see while a sheet is locked; the stored reason (which names the request) stays internal.
            'reason' => $sheet->lock_reason ? __('This split sheet is currently in process by another request.') : null,
            // Staff need the owner to warn that an amendment reaches another
            // customer's requests; the panel pairs it with the usage list.
            'profileid' => (int) $sheet->profileid,
            'members' => $sheet->members->map(fn($m) => [
                'id' => (string) $m->id,
                'name' => $m->name,
                'role' => $m->role,
                'share' => (float) $m->share,
                'email' => $m->email,
                'ktp_num' => $m->ktp_num,
                'phone' => $m->phone,
                'publisher' => $m->publisher,
                'lmk' => $m->lmk,
            ])->all(),
            'primaryArtist' => $sheet->primary_artist,
        ];
    }

    /**
     * open: nobody (a release's own sheet). ready: its owner or a member.
     * established: members only.
     */
    public function isSelectable(SplitSheet $sheet, User $user): bool
    {
        return match ($sheet->state) {
            'ready' => $this->isOwner($sheet, $user) || $this->isMember($sheet, $user),
            'established' => $this->isMember($sheet, $user),
            default => false,
        };
    }

    /** Only the owner may change a ready sheet's list, and never while a round holds it. */
    public function isEditable(SplitSheet $sheet, User $user): bool
    {
        return $sheet->state === 'ready' && ! $sheet->lock_reason && $this->isOwner($sheet, $user);
    }

    public function isOwner(SplitSheet $sheet, User $user): bool
    {
        return $user->profile && (int) $sheet->profileid === (int) $user->profile->id;
    }

    /** Reads the loaded members, so a list of sheets costs no query per sheet. */
    public function isMember(SplitSheet $sheet, User $user): bool
    {
        if (! $user->email) {
            return false;
        }

        return $sheet->members->contains(
            fn($m) => strcasecmp((string) $m->email, $user->email) === 0
        );
    }
}
