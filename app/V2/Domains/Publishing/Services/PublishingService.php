<?php

namespace App\V2\Domains\Publishing\Services;

use App\V2\Domains\Common\Services\SpotifyArtistService;
use App\Exceptions\Publishing\InvalidRequestStatusException;
use App\Exceptions\Publishing\InvalidSendingStatusException;
use App\Models\User\Profile;
use App\Models\User\User;
use App\Notifications\Admin\Publishing\Cancelled as AdminCancelledNotification;
use App\Notifications\Admin\Publishing\Completed as AdminCompletedNotification;
use App\Notifications\Admin\Publishing\Submission as AdminSubmissionNotification;
use App\Notifications\Customer\Publishing\Completed as CustomerCompletedNotification;
use App\V2\Domains\Aggregator\Models\Release;
use App\V2\Domains\Aggregator\Models\Track;
use App\V2\Domains\Common\Helpers\ShareHelper;
use App\V2\Domains\Common\Services\AdminScope;
use App\V2\Domains\Publishing\Models\Publishing;
use App\V2\Domains\Publishing\Models\PublishingTrack;
use App\V2\Domains\Publishing\Models\Signee;
use App\V2\Domains\Publishing\Models\SigningRound;
use App\V2\Domains\Publishing\Models\SplitSheet;
use App\V2\Domains\Publishing\Notifications\GuestCancelled;
use App\V2\Domains\Publishing\Notifications\GuestSigning;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Two different questions live in this class, and conflating them is the bug
 * this note exists to prevent.
 *
 *   AdminScope ($scope)      — "may the CALLER do this?" A permission question
 *                              about the person clicking: may they set a status,
 *                              may they edit a request outside EDITABLE. Answered
 *                              by the admin surface plus a permission.
 *
 *   SubjectResolver ($subjects) — "whose material is this?" An ownership question
 *                              about the record: which split sheets, tracks and
 *                              releases are reachable, and whose email must lead
 *                              the roster. Always the request's OWNER, never the
 *                              staff member.
 *
 * They are independent. Staff pass the first and are irrelevant to the second;
 * a customer happens to be both at once, which is exactly why the two drifted
 * into one rule before — the admin copy of the visibility rules lost its
 * membership test and held staff to a stricter bar than the customer whose
 * request it was.
 *
 * When adding a check here, decide which question it asks before reaching for
 * either dependency.
 */
class PublishingService
{
    /** Statuses a request can be edited (and resubmitted) from. */
    public const EDITABLE = ['draft', 'rejected', 'expired'];

    public function __construct(
        private readonly SplitSheetPresenter $presenter,
        private readonly SigningService $signing,
        private readonly AdminScope $scope,
        private readonly PublishingTrackService $records,
        private readonly PublishingHistoryService $history,
        private readonly SubjectResolver $subjects,
        private readonly RosterChangeNotifier $notifier,
    ) {
    }

    /** Statuses from which a signing round may be (re)started by admin. */
    public const SIGNABLE = ['draft', 'rejected', 'expired', 'pending'];

    /**
     * Save a draft, or save and submit when $data['status'] === 'pending'.
     *
     * $profileId is the OWNER of the record, which is not always the actor: an
     * admin saves on a customer's behalf. Callers pass it explicitly rather than
     * letting the service infer it, so the two never get confused.
     *
     * $editableOnly false lets staff edit a request in any status; customers are
     * always held to self::EDITABLE.
     */
    public function save(array $data, User $user, ?int $id = null, ?int $profileId = null, bool $editableOnly = true): Publishing
    {
        $profileId ??= (int) $user->profile->id;

        // What the transaction decided that the world outside it has to act on.
        // Returned rather than written through a by-reference parameter: this
        // save now produces three independent signals (did it submit, who hears
        // about a roster change, who needs a signing link), and three &$flags
        // threaded through a 140-line closure is how the fourth gets added
        // without anybody noticing.
        [$publishing, $signals] = DB::transaction(function () use ($data, $user, $profileId, $id, $editableOnly) {
            $signals = ['submitted' => false, 'recipients' => null, 'invited' => []];


            // One save per profile at a time: two quick submits cannot both pass
            // the duplicate-track check below.
            Profile::whereKey($profileId)->lockForUpdate()->first();

            // Only a stored recording is ever linked; a manual entry has neither.
            // The two ids are mutually exclusive — a request draws on a catalogue
            // track or on a described recording, never both.
            if (! $this->usesExistingTrack($data)) {
                $data['track_id'] = null;
                $data['publishing_track_id'] = null;
            } elseif (! empty($data['publishing_track_id'])) {
                $data['track_id'] = null;
            } else {
                $data['publishing_track_id'] = null;
            }

            // Customers may only reach their own rows. Staff resolve by key alone,
            // because an admin edit may be the very thing that changes the owner.
            $publishing = $id
                ? Publishing::when($editableOnly, fn ($q) => $q->where('profileid', $profileId))
                    ->whereKey($id)->lockForUpdate()->firstOrFail()
                : new Publishing();

            if ($editableOnly && $publishing->exists && ! in_array($publishing->status, self::EDITABLE, true)) {
                throw new InvalidRequestStatusException($publishing->status, self::EDITABLE);
            }

            $this->guardOwnership($data, $user, $profileId);

            if ($this->usesExistingTrack($data)) {
                $data = array_merge($data, ! empty($data['publishing_track_id'])
                    ? $this->recordMetadata(PublishingTrack::findOrFail((int) $data['publishing_track_id']))
                    : $this->trackMetadata(Track::findOrFail((int) $data['track_id'])));
            }

            $this->guardDuplicateTrack($data, $profileId, $publishing->exists ? (int) $publishing->id : null);

            if (empty($data['performer']) && ! empty($data['primaryartists'])) {
                $data['performer'] = implode(', ', array_column($data['primaryartists'], 'name'));
            }

            $data['sync_license_type'] ??= Profile::whereKey($profileId)->value('sync_license_type') ?? 'exclusive';
            // publishings.language is NOT NULL; a draft may not have picked one yet.
            $data['language'] ??= 'id';
            $data['primaryartists'] = SpotifyArtistService::withIds(array_values($data['primaryartists'] ?? []));
            $data['instrumental'] = (bool) ($data['instrumental'] ?? false);

            // A record being re-edited from an editable status is starting over:
            // its old sheet link, deadline and rejection reason no longer apply.
            // A staff edit of a live record (review/completed/cancelled) is a
            // correction, not a restart — clearing those there would sever a
            // completed request from the sheet it established and erase the
            // rejection text the customer is still reading.
            $restarting = ! $publishing->exists
                || in_array($publishing->getOriginal('status'), self::EDITABLE, true);

            // A rejected request resubmitted by its customer is a revision, not a
            // first submission — the history line below says which.
            $wasRejected = $publishing->exists
                && $publishing->getOriginal('status') === 'rejected';

            $fields = collect($data)->except(['status', 'songwriters']);

            if (! $restarting) {
                // Only move the sheet when a value was actually supplied.
                $fields = $fields->reject(
                    fn ($value, $key) => $key === 'split_sheet_id' && $value === null
                );
            }

            $publishing->fill($fields->all());
            $publishing->profileid = $profileId;

            // A customer save restarts the request, so it returns to draft and is
            // moved on by the submit below. A staff save is a correction and must
            // not silently demote the record — a completed request edited by an
            // admin stays completed. Any deliberate change comes from the status
            // override the controller applies after this.
            if (! ($publishing->exists && $this->scope->allows('edit-publishing'))) {
                $publishing->status = 'draft';
            }
            // Write to whatever is authoritative. From submit until a decision the
            // SIGNEES are the roster in play: submit() clears this column and
            // serializePublishing() reads the signees instead. Writing the JSON
            // here anyway repopulated a column that is deliberately empty, and the
            // form then read that frozen copy forever while signing carried on —
            // invisible, because the first save writes back what it just read.
            $round = $publishing->exists
                ? $publishing->currentRound()->first()
                : null;

            $inFlight = $round !== null
                && in_array($round->status, ['open', 'completed'], true)
                && $this->scope->allows('edit-publishing');

            if (! $inFlight) {
                $publishing->songwriters = json_encode($data['songwriters'] ?? []);
            }

            if ($restarting) {
                $publishing->due_date = null;
                $publishing->reason = null;
                $publishing->rejectorid = null;
            }

            $publishing->save();

            // Customers submit by saving with status=pending. Staff do not: the
            // condition is on the PAYLOAD, not on a transition, so an admin editing
            // an already-pending request would open a second round and re-notify
            // everyone on every save. Staff use the Start signing action instead.
            if (($data['status'] ?? 'draft') === 'pending' && ! $this->scope->allows('edit-publishing')) {
                $this->submit($publishing, $user);
                $signals['submitted'] = true;

                $this->history->record(
                    $publishing,
                    $wasRejected ? 'resubmit' : 'submit',
                    $wasRejected ? 'Request resubmitted after revision' : 'Request submitted by user',
                );
            }

            // A shared record is corrected for every request using it — that is
            // the point of editing it through the request rather than separately.
            if ($this->scope->allows('edit-publishing')) {
                // The roster edit lands on the signees, with its own history line:
                // "request edited" would not say which names or shares moved.
                if ($inFlight) {
                    // A FROZEN COPY, not the models. replaceRoster() happens to
                    // re-fetch its own instances, so holding the collection would
                    // work today — and would stop working the moment anyone
                    // optimises that re-fetch away, because before and after
                    // would then be the same objects, the diff would be empty,
                    // and this feature would silently notify nobody with every
                    // test still green. Snapshot to arrays and the trap cannot
                    // be sprung.
                    $beforeRows = $round->signees()->get()->map(fn ($s) => [
                        'name' => $s->full_name, 'email' => $s->email, 'role' => $s->role,
                        'share' => (float) $s->share, 'ktp_num' => $s->ktp_num, 'phone' => $s->phone,
                        'publisher' => $s->publisher, 'lmk' => $s->lmk,
                    ])->all();

                    $before = array_map(fn ($r) => ['name' => $r['name'], 'share' => $r['share']], $beforeRows);

                    $invited = $this->signing->replaceRoster($round, $data['songwriters'] ?? [], $user);

                    $afterRows = $round->signees()->get();
                    $diff = RosterDiff::between($beforeRows, $afterRows);

                    // No reason is collected on this path: the request form has
                    // no such field, and adding a mandatory one to every save —
                    // most of which do not touch the roster — is a bigger change
                    // than this feature. The mail says to contact us instead.
                    $recipients = $diff->isEmpty()
                        ? new RecipientSet(invited: count($invited))
                        : $this->notifier->resolveForRound($diff, $publishing, $afterRows)
                            ->withInvited(count($invited));

                    $signals['recipients'] = $recipients;
                    $signals['invited'] = $invited;

                    $this->history->record(
                        $publishing,
                        'adminEditRoster',
                        $this->rosterChangeMessage($before, $afterRows, $recipients),
                    );
                }

                if ($publishing->publishing_track_id) {
                    $this->records->syncFromRequest($publishing);
                }

                $publishing->wasRecentlyCreated
                    ? $this->history->record($publishing, 'adminCreate', 'Request created by admin')
                    : $this->history->record($publishing, 'adminEdit', 'Request edited by admin');
            }

            return [$publishing, $signals];
        });

        // Only on a real submission. notifySubmitted() keys off the record's
        // status, which is 'pending' or 'review' for the whole time a round is in
        // flight — so an admin correcting a roster re-announced the submission to
        // every admin, and at review re-announced completion to the customer too.
        if ($signals['submitted']) {
            $this->notifySubmitted($publishing);
        }

        // A staff roster edit is no longer silent. The decision it reverses —
        // "consent is handled by contacting the songwriter" — stands for the
        // SIGNATURES, which are still not invalidated; what changed is that the
        // songwriter is now told their agreed share moved.
        //
        // Swallowed for the same reason as in SplitSheetService::amend(): the
        // save is committed, and a mail failure must not be reported to the
        // admin as a failed save.
        try {
            if ($signals['recipients'] instanceof RecipientSet) {
                $this->notifier->dispatch($signals['recipients']);
            }

            $this->notifier->inviteAdded($signals['invited']);
        } catch (\Throwable $e) {
            Log::error('Publishing request saved, but its roster notifications could not be queued.', [
                'publishing_id' => $publishing->id,
                'message' => $e->getMessage(),
            ]);
        }

        return $publishing;
    }

    /** Open the next round, or go straight to review on an established sheet. Runs inside save()'s transaction. */
    protected function submit(Publishing $publishing, User $user): void
    {
        $sheet = $publishing->split_sheet_id
            ? SplitSheet::with('members')->whereKey($publishing->split_sheet_id)->lockForUpdate()->first()
            : null;

        if ($sheet && $sheet->lock_reason) {
            // The gate rejects any lock, including this request's own — saying
            // another request holds it would be false in that case.
            $mine = $sheet->lock_reason === "Locked by request #{$publishing->id}";

            throw ValidationException::withMessages(['split_sheet_id' => [$mine
                ? __('This request already has a signing round in progress.')
                : __('This split sheet is currently in process by another request. You can submit once it is finished.'),
            ]]);
        }
        // As in guardOwnership: the sheet must suit the request's OWNER, who is
        // not the actor when staff submit on a customer's behalf. One rule now,
        // pointed at the subject rather than branching on who is asking.
        $owner = (int) $publishing->profileid;
        $subject = $this->subjects->forProfile($owner);

        if ($sheet && ! $this->presenter->isSelectable($sheet, $subject)) {
            throw ValidationException::withMessages(['split_sheet_id' => [__('You cannot use this split sheet.')]]);
        }

        // Whether the roster comes from the sheet or the draft turns on who owns
        // the sheet, so it too is asked about the owner. isEditable() is exactly
        // the expression the two branches used to spell out separately:
        // ready && not locked && owned.
        $sheetIsTheirs = $sheet && $this->presenter->isEditable($sheet, $subject);

        $roster = $sheet && ! $sheetIsTheirs
            ? $sheet->members->map(fn ($m) => [
                'name' => $m->name, 'email' => $m->email, 'role' => $m->role, 'share' => $m->share,
                'ktp_num' => $m->ktp_num, 'phone' => $m->phone, 'publisher' => $m->publisher, 'lmk' => $m->lmk,
            ])->all()
            : json_decode($publishing->songwriters ?? '[]', true);

        // A submit clears publishings.songwriters once the roster has become the
        // round's signees, so a RESTART finds it empty and would open a round with
        // nobody in it — which completes immediately and skips signing entirely.
        // The sheet is the roster of record by then, so fall back to it.
        if (($roster === [] || $roster === null) && $sheet) {
            $roster = $sheet->members->map(fn ($m) => [
                'name' => $m->name, 'email' => $m->email, 'role' => $m->role, 'share' => $m->share,
                'ktp_num' => $m->ktp_num, 'phone' => $m->phone, 'publisher' => $m->publisher, 'lmk' => $m->lmk,
            ])->all();
        }

        $established = $sheet?->state === 'established';

        // Reusing an established sheet skips signing entirely: no round, no
        // signees, no establishment. The sheet stays the roster of record and the
        // request goes straight to review.
        if ($established) {
            $publishing->fill([
                'published_at' => now(),
                'status' => 'review',
                'contract_expired_at' => now()->addYears(5),
                'contract_auto_renew' => false,
            ]);
            $publishing->finished_at = now();
            $publishing->songwriters = null;
            $publishing->save();
            return;
        }

        $round = SigningRound::create([
            'publishing_id' => $publishing->id,
            'split_sheet_id' => $sheet?->id,
            'round_no' => (int) $publishing->rounds()->max('round_no') + 1,
            'status' => $established ? 'completed' : 'open',
            'opened_at' => now(),
            'due_date' => now()->addDays(5)->toDateString(),
            'closed_at' => $established ? now() : null,
        ]);

        // The request's OWNER auto-accepts (they submitted the request); the rest
        // sign. Keyed on the owner, not the actor, so admin "Start signing"
        // behaves identically to a customer submit.
        $ownerEmail = (string) $publishing->requestor?->user?->email;

        foreach ($roster as $writer) {
            $accepted = strcasecmp((string) $writer['email'], $ownerEmail) === 0;

            // publishingid is a NOT NULL FK outside $fillable: set it before the first save (#G1).
            $signee = new Signee([
                'signing_round_id' => $round->id,
                'full_name' => $writer['name'],
                'email' => $writer['email'],
                'ktp_num' => $writer['ktp_num'] ?? null,
                'phone' => $writer['phone'] ?? null,
                'publisher' => $writer['publisher'] ?? null,
                'lmk' => $writer['lmk'] ?? null,
                'role' => $writer['role'],
                'share' => round((float) $writer['share'], 3),
                'token' => (string) Str::uuid(),
                'profileid' => $publishing->profileid,
                'status' => $accepted ? 'accepted' : 'pending',
                'accept_terms' => $accepted,
                'accepted_at' => $accepted ? now() : null,
            ]);
            $signee->publishingid = $publishing->id;
            $signee->save();
        }

        if ($sheet && ! $established) {
            $sheet->forceFill(['lock_reason' => "Locked by request #{$publishing->id}"])->save();
        }

        $publishing->fill([
            'published_at' => now(),
            'due_date' => $round->due_date,
            'status' => $established ? 'review' : 'pending',
            'contract_expired_at' => now()->addYears(5),
            'contract_auto_renew' => false,
        ]);
        $publishing->finished_at = $established ? now() : null;
        $publishing->songwriters = null;
        $publishing->save();

        // Every signee already accepted (e.g. a sole writer): complete the round now.
        if (! $established && ! $round->signees()->where('status', 'pending')->exists()) {
            $this->signing->complete($round);
        }
    }

    public function cancel(Publishing $publishing): void
    {
        if ($publishing->status !== 'pending') {
            throw new InvalidRequestStatusException($publishing->status, ['pending']);
        }

        DB::transaction(fn () => $this->signing->close($publishing, 'cancelled'));

        Notification::send(User::getByNotificationCategory('publishing'), new AdminCancelledNotification($publishing));
        foreach ($publishing->signees as $signee) {
            $signee->sendNotification(new GuestCancelled($signee));
        }
    }

    /**
     * Open a signing round deliberately, rather than as a side effect of a save.
     *
     * submit() will happily open a second round on top of a live one — round_no is
     * just max+1, and its only guard is the sheet's own lock, which is never taken
     * for an established sheet and does not exist when there is no sheet. So the
     * previous round is closed first. That also invalidates the old signees'
     * tokens: without it, links from the abandoned round stay usable.
     */
    public function startSigning(Publishing $publishing, User $user): void
    {
        if (! in_array($publishing->status, self::SIGNABLE, true)) {
            throw new InvalidSendingStatusException();
        }

        DB::transaction(function () use ($publishing, $user) {
            $open = $publishing->rounds()->where('status', 'open')->first();

            if ($open) {
                // NOT SigningService::close() — that writes its status argument to
                // the publishing row too and stamps finished_at, which would end
                // the very request we are reopening.
                $this->signing->abandonRound($publishing);
            }

            // submit() owns the transition: it sets status ('review' when the sheet
            // is established and signing is skipped, otherwise 'pending'),
            // published_at, due_date, the contract fields and finished_at.
            $this->submit($publishing, $user);

            $this->history->record(
                $publishing,
                $open ? 'adminRestartSigning' : 'adminStartSigning',
                $open ? 'Signing restarted by admin; previous round closed' : 'Signing started by admin',
            );
        });

        $this->notifySubmitted($publishing);
    }

    public function resend(Signee $signee): void
    {
        $round = $signee->round;

        $signable = $signee->status === 'pending'
            && $round !== null
            && in_array($round->status, ['open', 'completed'], true);

        if (! $signable) {
            throw new InvalidSendingStatusException();
        }

        $signee->sendNotification(new GuestSigning($signee));
    }

    protected function notifySubmitted(Publishing $publishing): void
    {
        if (! in_array($publishing->status, ['pending', 'review'], true)) {
            return;
        }

        $publishing->load('signees', 'requestor.user');
        $admins = User::getByNotificationCategory('publishing');
        Notification::send($admins, new AdminSubmissionNotification($publishing));

        if ($publishing->status === 'review') {
            Notification::send($admins, new AdminCompletedNotification($publishing));
            Notification::send($publishing->requestor->user, new CustomerCompletedNotification($publishing));
            return;
        }

        foreach ($publishing->signees->where('status', 'pending') as $signee) {
            $signee->sendNotification(new GuestSigning($signee));
        }
    }

    protected function usesExistingTrack(array $data): bool
    {
        return (! empty($data['track_id']) || ! empty($data['publishing_track_id']))
            && in_array($data['source'] ?? null, ['existing_release', 'established_split'], true);
    }

    /** The stored recording is the source of truth for its own metadata. */
    protected function recordMetadata(PublishingTrack $record): array
    {
        return [
            'title' => $record->title,
            'other_title' => $record->other_title,
            'sample' => $record->sample,
            'performer' => $record->performer(),
            'primaryartists' => $record->primaryartists ?? [],
            'instrumental' => (bool) $record->instrumental,
            'duration_minute' => intdiv((int) $record->duration, 60),
            'duration_second' => (int) $record->duration % 60,
            'genre' => $record->genre,
            'language' => $record->language ?: 'id',
            'iswc' => $record->iswc,
            'isrc' => $record->isrc,
        ];
    }

    /** The stored track is the source of truth for a catalog track. */
    protected function trackMetadata(Track $track): array
    {
        return [
            'title' => $track->title,
            'other_title' => null,
            'sample' => $track->sample,
            'performer' => implode(', ', array_column($track->primaryartists ?? [], 'name')),
            'primaryartists' => $track->primaryartists ?? [],
            'instrumental' => (bool) $track->instrumental,
            'duration_minute' => intdiv((int) $track->duration, 60),
            'duration_second' => (int) $track->duration % 60,
            'genre' => $track->genre,
            'language' => $track->titlelang ?: 'id',
            'iswc' => $track->iswc,
            'isrc' => $track->isrc,
        ];
    }

    /**
     * Only attach what the caller owns or may use.
     *
     * A track is attachable when the caller owns it, OR when it carries a sheet
     * the caller may select (a member reaching it via an established sheet's own
     * track list — Step 1's "start from an established split" flow — never owns
     * the track itself). Mirrors the exact rule SplitSheetPresenter::isSelectable
     * already applies to the sheet id, so a track and its own sheet are never
     * judged by two different rules.
     */
    /** Before → after, as plain text for publishing_histories.message. */
    protected function rosterChangeMessage(array $before, $after, RecipientSet $recipients): string
    {
        return sprintf(
            "Signing roster edited by admin.\nBefore: %s\nAfter: %s\n%s",
            ShareHelper::rosterLine($before),
            ShareHelper::rosterLine(
                collect($after)->map(fn ($s) => ['name' => $s->full_name, 'share' => $s->share])->all(),
            ),
            $recipients->summary(),
        );
    }

    protected function guardOwnership(array $data, User $user, int $profileId): void
    {
        // One rule, not two. The admin branch that used to live here asked
        // isSelectableFor(), which had no membership test — so staff were held to
        // a stricter rule than the customer whose request it was, and a
        // co-writer's request could not be saved by admin at all.
        $subject = $this->subjects->forProfile($profileId);

        if (! empty($data['track_id'])) {
            $track = Track::with('splitSheet.members')->find((int) $data['track_id']);
            $ownsTrack = $track && (int) $track->profileid === $profileId;
            $viaSheet = $track && $track->splitSheet
                && $this->presenter->isSelectable($track->splitSheet, $subject);

            if (! $track || (! $ownsTrack && ! $viaSheet)) {
                throw ValidationException::withMessages(['track_id' => [__('The selected track is not available.')]]);
            }
        }

        // Same rule for a described recording: owned, or reachable through a sheet
        // the owner may select.
        if (! empty($data['publishing_track_id'])) {
            $record = PublishingTrack::with('splitSheet.members')->find((int) $data['publishing_track_id']);
            $owns = $record && (int) $record->profileid === $profileId;
            $viaSheet = $record && $record->splitSheet
                && $this->presenter->isSelectable($record->splitSheet, $subject);

            if (! $record || (! $owns && ! $viaSheet)) {
                throw ValidationException::withMessages([
                    'publishing_track_id' => [__('The selected recording is not available.')],
                ]);
            }
        }

        if (! empty($data['release_id']) && ! Release::whereKey((int) $data['release_id'])->where('profileid', $profileId)->exists()) {
            throw ValidationException::withMessages(['release_id' => [__('The selected release is not available.')]]);
        }

        if (! empty($data['split_sheet_id'])) {
            $sheet = SplitSheet::with('members')->find((int) $data['split_sheet_id']);

            if (! $sheet || ! $this->presenter->isSelectable($sheet, $subject)) {
                throw ValidationException::withMessages(['split_sheet_id' => [__('The selected split sheet is not available.')]]);
            }
        }
    }

    /**
     * One live request per song per profile (cancelled ones free it). The song
     * is the catalog track, or — for any request that has one — its ISRC, so a
     * manual entry of the same recording is caught too. A draft with no ISRC
     * yet is only checked by track.
     */
    protected function guardDuplicateTrack(array $data, int $profileId, ?int $exceptId): void
    {
        if (! empty($data['track_id'])
            && Publishing::holdingTrackFor($profileId, $exceptId)->where('track_id', (int) $data['track_id'])->exists()) {
            throw ValidationException::withMessages(['track_id' => [__('You already have a publishing request for this track.')]]);
        }

        $isrc = $this->normalizeIsrc($data['isrc'] ?? null);
        if ($isrc === '') {
            return;
        }

        $taken = Publishing::activeFor($profileId, $exceptId)
            ->whereRaw("REPLACE(REPLACE(UPPER(TRIM(isrc)), '-', ''), ' ', '') = ?", [$isrc])
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages(['isrc' => [__('You already have a publishing request for this ISRC.')]]);
        }
    }

    /** Uppercase, no spaces or hyphens: "id-aaa-26-00001" and "IDAAA2600001" are the same code. */
    /** One definition of ISRC identity, so the unique index and this guard agree. */
    protected function normalizeIsrc(?string $isrc): string
    {
        return PublishingTrack::normalizeIsrc($isrc);
    }
}
