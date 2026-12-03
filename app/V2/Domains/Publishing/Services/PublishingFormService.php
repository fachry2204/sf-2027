<?php

namespace App\V2\Domains\Publishing\Services;

use App\Models\User\Profile;
use App\Models\User\User;
use App\V2\Domains\Aggregator\Models\Track;
use App\V2\Domains\Aggregator\Services\TrackService;
use App\V2\Domains\Common\Services\AdminScope;
use App\V2\Domains\Common\Services\ProfileOptionService;
use App\V2\Domains\Publishing\Models\Publishing;
use App\V2\Domains\Publishing\Services\PublishingTrackService;

class PublishingFormService
{
    public function __construct(
        private readonly TrackService $trackService,
        private readonly ProfileOptionService $profiles,
        private readonly AdminScope $scope,
        private readonly PublishingTrackService $records,
        private readonly SubjectResolver $subjects,
    ) {
    }

    /**
     * @param  int|null  $profileId  admin scope only: the customer this form is for.
     */
    public function getForm(?int $id = null, ?int $profileId = null): array
    {
        $user = current_user();
        $isAdmin = $this->canAssign($user);

        // In admin scope the owner is chosen, not inherited. The feature and
        // company gates are customer-side rules and are deliberately skipped:
        // staff act on behalf of accounts those rules would otherwise block.
        $profile = $isAdmin && $profileId
            ? Profile::findOrFail($profileId)
            : $user->profile;

        if (! $isAdmin) {
            if (! $profile?->feature_publishing) {
                abort(403, __('Publishing is not enabled for this account.'));
            }

            // New requests need a personal profile; existing drafts stay editable.
            if (! $id && ! $profile->canRequestPublishing()) {
                abort(403, __('Company profiles cannot create publishing requests.'));
            }
        }

        $publishing = null;
        if ($id) {
            // Staff edit any status and resolve by key; the owner then follows
            // the record rather than the caller.
            $publishing = Publishing::query()
                ->when(! $isAdmin, fn ($q) => $q
                    ->where('profileid', $profile->id)
                    ->whereIn('status', PublishingService::EDITABLE))
                ->with('splitSheet.members')
                ->findOrFail($id);

            if ($isAdmin) {
                $profile = Profile::findOrFail($publishing->profileid);
            }
        }

        return [
            'success' => true,
            'scope' => $isAdmin ? 'admin' : 'customer',
            'capabilities' => $this->capabilities($user),
            'currentUser' => $this->currentUser(
                $isAdmin && $profile ? $this->subjects->forProfile((int) $profile->id) : $user,
                $profile,
            ),
            'options' => ['profiles' => $isAdmin ? $this->profiles->firstPage($profile?->id) : []],
            // The SUBJECT, not the caller. The query is already scoped by profile,
            // but each track embeds its split sheet, and present() answers
            // selectable/editable/isMember about whoever is passed here. Judged as
            // the admin, every track reported "you are not a member of this
            // established split sheet" — the admin is neither owner nor member of
            // any customer's sheet.
            'releases' => $profile ? $this->trackService->getReleasedReleasesWithTracks(
                (int) $profile->id,
                $this->subjects->forProfile((int) $profile->id),
            ) : [],
            // Tracks this profile already holds in another request (the one being edited excluded).
            'requestedTrackIds' => $profile ? Publishing::holdingTrackFor((int) $profile->id, $id)
                ->pluck('track_id')
                ->map(fn ($trackId) => (int) $trackId)
                ->unique()
                ->values()
                ->all() : [],
            'publishing' => $publishing ? $this->serializePublishing($publishing) : null,
        ];
    }

    protected function capabilities(User $user): array
    {
        return [
            'canSelectProfile' => $this->canAssign($user),
            'canEditNote' => false,
            'canSetStatus' => $this->scope->allows('manage-publishing-status'),
            'canSetAggregator' => false,
            'songwriterVariant' => 'freeform',
        ];
    }

    /**
     * May this user put a request in someone else's name?
     *
     * Both halves matter: the admin surface must be serving this request, and
     * the caller must hold the permission. A staff member using the customer
     * pages is a customer, whatever they are allowed to do elsewhere.
     */
    protected function canAssign(User $user): bool
    {
        return $this->scope->allows('create-publishing', 'edit-publishing');
    }

    protected function currentUser(User $user, $profile): array
    {
        return [
            'id' => $user->id,
            'full_name' => $user->full_name,
            'email' => $user->email,
            'ktp_num' => $profile->ktp_num ?? '',
            'phone' => $profile->phone ?? '',
        ];
    }

    protected function serializePublishing(Publishing $p): array
    {
        $track = $p->track_id ? Track::find($p->track_id) : null;
        $round = $p->currentRound()->first();
        $sheet = $p->splitSheet;

        return [
            'id' => (int) $p->id,
            // The owner. Admin edit mode needs it so a save does not silently
            // reassign the record to whoever the picker happens to default to.
            'profileid' => (int) $p->profileid,
            'release_id' => $p->release_id ? (int) $p->release_id : null,
            'track_id' => $p->track_id ? (int) $p->track_id : null,
            'publishing_track_id' => $p->publishing_track_id ? (int) $p->publishing_track_id : null,
            // Editing a shared recording corrects it for every request using it,
            // so the admin form warns when this is above one.
            'publishing_track_shared_count' => $this->records->sharedCount($p->publishing_track_id),
            'split_sheet_id' => $p->split_sheet_id ? (int) $p->split_sheet_id : null,
            'title' => $p->title ?? '',
            'other_title' => $p->other_title,
            'sample' => $p->sample,
            'performer' => $p->performer ?? '',
            // Rows saved before the request kept its own copy read both from their track.
            'primaryartists' => $p->primaryartists ?? $track?->primaryartists ?? [],
            'instrumental' => $p->primaryartists !== null ? (bool) $p->instrumental : (bool) ($track?->instrumental ?? false),
            'duration_minute' => (int) ($p->duration_minute ?? 0),
            'duration_second' => (int) ($p->duration_second ?? 0),
            'genre' => $p->genre ? (int) $p->genre : null,
            'language' => $p->language ?? 'id',
            'iswc' => $p->iswc,
            'isrc' => $p->isrc ?? '',
            'note' => $p->note,
            'status' => $p->status ?? 'draft',
            // A signing round is in flight. The admin roster editor gates on THIS,
            // not on `status`, which the admin dropdown writes raw with no round.
            'round_in_flight' => $round !== null && in_array($round->status, ['open', 'completed'], true),
            'source' => $p->source,
            'accept_terms' => (bool) $p->accept_terms,
            // An established sheet is the roster of record (a reuse opens no round,
            // so there are no signees to fall back to). Otherwise a rejected/expired
            // request has no draft JSON (submit cleared it) — reopen from the signees.
            'songwriters' => $sheet && $sheet->state === 'established'
                ? $sheet->members->map(fn ($m) => [
                    'name' => $m->name, 'email' => $m->email, 'role' => $m->role, 'share' => (float) $m->share,
                    'ktp_num' => $m->ktp_num, 'phone' => $m->phone, 'publisher' => $m->publisher, 'lmk' => $m->lmk,
                ])->all()
                : ($p->songwriters !== null
                    ? (json_decode($p->songwriters, true) ?: [])
                    : $p->signees->map(fn ($s) => [
                        'name' => $s->full_name, 'email' => $s->email, 'role' => $s->role, 'share' => (float) $s->share,
                        'ktp_num' => $s->ktp_num, 'phone' => $s->phone, 'publisher' => $s->publisher, 'lmk' => $s->lmk,
                    ])->values()->all()),
        ];
    }
}
