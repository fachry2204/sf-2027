<?php

namespace App\V2\Domains\Publishing\Services;

use App\Models\User\User;
use App\V2\Domains\Common\Helpers\ShareHelper;
use App\V2\Domains\Aggregator\Models\Track;
use App\V2\Domains\Aggregator\Services\TrackService;
use App\V2\Domains\Publishing\Models\Member;
use App\V2\Domains\Publishing\Models\Publishing;
use App\V2\Domains\Publishing\Models\PublishingTrack;
use App\V2\Domains\Publishing\Models\SigningRound;
use App\V2\Domains\Publishing\Models\SplitSheet;
use App\V2\Domains\Publishing\Models\SplitSheetEstablishment;
use App\V2\Domains\Publishing\Services\SubjectResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class SplitSheetService
{
    public function __construct(
        private readonly TrackService $trackService,
        private readonly SplitSheetPresenter $presenter,
        private readonly PublishingTrackService $publishingTracks,
        private readonly PublishingTrackPresenter $publishingTrackPresenter,
        private readonly PublishingHistoryService $history,
        private readonly SubjectResolver $subjects,
        private readonly SigningService $signing,
        private readonly RosterChangeNotifier $notifier,
    ) {
    }

    /**
     * Sheets the user can see: ones they created, OR ones where their email is
     * a member. No special handling for unregistered emails.
     *
     * G1: the SAME visibility scope guards every sheet read (list AND detail).
     */
    public function listForUser(User $user): array
    {
        $sheets = SplitSheet::query()
            ->with('members')
            ->where(fn($q) => $this->visibleTo($q, $user))
            ->get();

        // One query for every sheet's described recordings, instead of one per
        // sheet inside the map below.
        $this->publishingTracks->primeForSheets($sheets->pluck('id')->all());

        return $sheets
            ->map(fn(SplitSheet $sheet) => $this->serialize($sheet, $user))
            ->values()
            ->all();
    }

    /** G1/O2: the ids of sheets the caller may see/use (creator OR member). */
    public function visibleSheetIdsFor(User $user): array
    {
        return SplitSheet::query()
            ->where(fn($q) => $this->visibleTo($q, $user))
            ->pluck('id')
            ->all();
    }

    /** G1: shared ownership guard — creator OR member-by-email. Null-safe for profile-less users. */
    protected function visibleTo($q, User $user): void
    {
        $profileId = optional($user->profile)->id;
        $q->where(function ($inner) use ($profileId, $user) {
            if ($profileId) {
                $inner->where('profileid', $profileId);
            }
            if ($user->email) {
                $inner->orWhereHas('members', fn($m) => $m->where('email', $user->email));
            }
        });
    }

    /**
     * $user is the SUBJECT — the caller for a customer, the record's owner for
     * staff. There is no admin branch any more: re-answering selectable/editable
     * for a different person is what let the two rule sets drift, and the admin
     * copy lost the membership test along the way.
     */
    protected function serialize(SplitSheet $sheet, User $user): array
    {
        return $this->presenter->present($sheet, $user) + [
            // decision 3: tracks whose split_sheet_id points at this sheet.
            'associatedTracks' => $this->associatedTracks($sheet, $user),
        ];
    }

    /**
     * Every track using this sheet — the same split_sheet_id column the release
     * wizard persists. One sheet can back many tracks (1-to-many).
     *
     * A1: reuses TrackService::serialize — no duplicated track serializer.
     * R3: scoped to the sheet's own profile so a member's view never leaks
     * another profile's private track metadata.
     */
    protected function associatedTracks(SplitSheet $sheet, User $user): array
    {
        $tracks = $this->trackService->getTracksBySheet($sheet->id, $user, $sheet->profileid);

        // A recording that was licensed and later released exists in both tables.
        // The real track wins: its ISRC was assigned by an admin at release
        // verification, the described one was typed by the customer.
        $seen = [];
        foreach ($tracks as $track) {
            $key = PublishingTrack::normalizeIsrc($track['isrc'] ?? null);
            if ($key !== '') {
                $seen[$key] = true;
            }
        }

        // A blank ISRC is never matched, so a submitted-but-unverified track
        // (ISRC is assigned only at verification) is listed alongside its
        // described counterpart until verification resolves it. Accepted.
        $described = $this->publishingTracks
            ->forSheet($sheet->id, $sheet->profileid)
            ->reject(fn (PublishingTrack $r) => isset($seen[$r->isrc]))
            ->map(fn (PublishingTrack $r) => $this->publishingTrackPresenter->present($r, $user))
            ->values()
            ->all();

        return array_merge($tracks, $described);
    }

    /**
     * Ensure a track has a sheet for its roster.
     *
     * No sheet yet + roster → create an OPEN sheet + members, link the track.
     * Owned open/ready sheet (this track's) → sync its members from the roster
     * (even an empty one, so clearing the roster clears the sheet's members too).
     * Referenced sheet (created by/for ANOTHER track, picked via "Select
     * Existing") → immutable to this track: its members are authoritative and
     * must never be overwritten by this track's (possibly empty) roster.
     * Established sheet → immutable, ignore the roster.
     */
    public function syncTrackSheet(Track $track, array $roster): void
    {
        if ($track->split_sheet_id) {
            $sheet = SplitSheet::find($track->split_sheet_id);
            if (
                $sheet
                && (int) $sheet->track_id === (int) $track->id       // owned by THIS track
                && in_array($sheet->state, ['open', 'ready'], true)
                && ! $sheet->lock_reason                             // never change a split while it is being signed
            ) {
                $this->syncMembers($sheet, $roster);
            }
            return;
        }

        // No sheet: only create when there is an actual roster to persist.
        if ($roster === []) {
            return;
        }

        $sheet = SplitSheet::create([
            'profileid' => $track->profileid,
            'title' => $track->title,                       // decision 7: auto-derive
            'track_id' => $track->id,
            'internal_number' => $this->nextInternalNumber($track),
            'state' => 'open',
        ]);

        $this->syncMembers($sheet, $roster);

        $track->split_sheet_id = $sheet->id;
        $track->save();
    }

    /**
     * Release approval flips the track's own open sheet to ready — the sheet is
     * now usable in publishing (and still editable there). Referenced sheets and
     * already-ready/established sheets are left untouched.
     */
    public function markTrackSheetReady(Track $track): void
    {
        if (! $track->split_sheet_id) {
            return;
        }

        $sheet = SplitSheet::find($track->split_sheet_id);
        if (
            ! $sheet
            || (int) $sheet->track_id !== (int) $track->id
            || $sheet->state !== 'open'
        ) {
            return;
        }

        $sheet->state = 'ready';
        $sheet->save();
    }

    /**
     * The roster a track's serialized form shows — from its linked sheet.
     *
     * O2: no fallback to the legacy JSON column — the back-compat seeder covers
     * legacy rows; a sheet-less track genuinely has no roster.
     */
    public function rosterForTrack(Track $track): array
    {
        if (!$track->split_sheet_id) {
            return [];
        }
        $sheet = SplitSheet::with('members')->find($track->split_sheet_id);
        if (!$sheet) {
            return [];
        }
        return $sheet->members->map(fn($m) => $this->memberToSongwriter($m))->values()->all();
    }

    /**
     * Replace the sheet's members with the roster.
     *
     * G3 diff-based: only insert/delete what changed (keyed on name|role|share|email)
     * so an unchanged save does not churn member ids. NOTE: the delete+insert churn
     * interacts with the signing-round system (member ids referenced by signees) —
     * to be discussed in a later brainstorm before that flow lands.
     */
    protected function syncMembers(SplitSheet $sheet, array $roster): void
    {
        $existing = $sheet->members->keyBy(
            fn($m) => $this->signature($m->name, $m->role, $m->share, $m->email)
        );

        $incoming = [];
        foreach ($roster as $writer) {
            $sig = $this->signature(
                $writer['name'] ?? '',
                $writer['role'] ?? 'author',
                $writer['share'] ?? null,
                $writer['email'] ?? null
            );
            $incoming[$sig] = $writer;
        }

        // Delete members no longer in the roster.
        foreach ($existing as $sig => $member) {
            if (!isset($incoming[$sig])) {
                $member->delete();
            }
        }

        // Insert members that are new (skip unchanged rows — O1 whitelist fields only).
        foreach ($incoming as $sig => $writer) {
            if (isset($existing[$sig])) {
                continue;
            }
            Member::create([
                'split_sheet_id' => $sheet->id,
                'name' => $writer['name'] ?? '',
                'role' => $writer['role'] ?? 'author',
                'email' => $writer['email'] ?? null,
                'share' => $writer['share'] ?? null,
                'ktp_num' => $writer['ktp_num'] ?? null,
                'phone' => $writer['phone'] ?? null,
                'publisher' => $writer['publisher'] ?? null,
                'lmk' => $writer['lmk'] ?? null,
            ]);
        }
    }

    /** A signing round completed on an existing sheet: its signed roster becomes the sheet. */
    public function establish(SplitSheet $sheet, array $roster): void
    {
        $sheet->load('members');
        $this->syncMembers($sheet, $roster);
        $sheet->state = 'established';
        $sheet->lock_reason = null;
        $sheet->save();
    }

    /**
     * An approved request with no sheet yet: create it already established from
     * the request's own copy of the track data. The track is linked when it still
     * exists; the sheet never depends on it.
     */
    public function createEstablishedFor(Publishing $publishing, array $roster): SplitSheet
    {
        $track = $publishing->track;

        $sheet = SplitSheet::create([
            'profileid' => $publishing->profileid,
            'title' => $publishing->title,
            'iswc' => $publishing->iswc,
            'track_id' => $track?->id,
            'internal_number' => $track
                ? $this->nextInternalNumber($track)
                : 'SS-P' . str_pad((string) $publishing->id, 6, '0', STR_PAD_LEFT),
            'state' => 'established',
        ]);

        $this->syncMembers($sheet->load('members'), $roster);

        if ($track) {
            $track->split_sheet_id = $sheet->id;
            $track->save();
        }

        return $sheet;
    }

    /** Canonical identity for diffing members. Email normalized (case + null/empty). */
    protected function signature(?string $name, ?string $role, $share, ?string $email): string
    {
        return implode('|', [$name, $role, (string) $share, strtolower(trim((string) $email))]);
    }

    /** Member row → the frontend Songwriter shape. Public: used by ReleaseService serialization. */
    public function memberToSongwriter(Member $m): array
    {
        return [
            'name' => $m->name,
            'role' => $m->role,
            'share' => (float) $m->share,
            'email' => $m->email,
            'ktp_num' => $m->ktp_num,
            'phone' => $m->phone,
            'publisher' => $m->publisher,
            'lmk' => $m->lmk,
        ];
    }

    /**
     * Human-friendly internal number: SS-<track id> — unique per source track,
     * no reliance on max(id) which can race or reuse after a delete.
     */
    protected function nextInternalNumber(Track $track): string
    {
        return 'SS-' . str_pad((string) $track->id, 6, '0', STR_PAD_LEFT);
    }

    /**
     * May staff act on this sheet on this customer's behalf?
     *
     * Reachability, not ownership. The earlier rule required the sheet to belong
     * to this customer, which was right while the endpoint accepted any id — a
     * typo could reprice a stranger's catalogue with a 200. The picker only
     * offers sheets this customer can SEE, so a co-writer amending a split they
     * are named in is the normal case, not an accident. An unreachable sheet is
     * still refused, which is what that guard was actually for.
     *
     * Spelled out rather than borrowing isSelectable(): that rule answers "which
     * sheet may a customer PICK for a new request", and for an established sheet
     * it means members only — excluding the owner. Reused here it locked owners
     * out of amending their own established sheets.
     *
     * Deliberately a grant beyond the customer's own rights: isEditable() is
     * ready-and-owner-only, so a customer cannot amend an established sheet at
     * all, nor one they merely belong to. Staff can. The controls are the
     * attribution, the per-request history entries, and the usage list shown
     * before the save.
     *
     * ONE rule, shared by amend(), usage() and the recipient preview. They used
     * to disagree: the two read endpoints demanded strict ownership while amend()
     * allowed membership, so staff could change a sheet the screens refused to
     * describe — and the panel's "this belongs to another customer" warning could
     * never fire, because the endpoint feeding it had already rejected exactly
     * that case. Reading and writing answering differently is the failure this
     * domain keeps repeating.
     */
    public function isReachableBy(SplitSheet $sheet, int $profileId): bool
    {
        $subject = $this->subjects->forProfile($profileId);
        $sheet->loadMissing('members');

        return $this->presenter->isOwner($sheet, $subject)
            || $this->presenter->isMember($sheet, $subject);
    }

    /**
     * Staff amendment of a sheet's roster, in ANY state.
     *
     * syncTrackSheet() refuses anything but open/ready, because a customer edit
     * must never move a split that has already been agreed. Staff may, and this
     * is the only path that lets them (DI-3).
     *
     * For an ESTABLISHED sheet the members change but the evidence does not: the
     * original establishment row stays frozen holding the roster as signed and
     * owning the signature files, and the amendment is appended beside it. Both
     * questions — what was signed, and what pays out — stay answerable.
     *
     * The sheet is SHARED: every request pointing at it is repriced by this, so
     * each one gets a history entry. The caller shows the count first
     * (SplitSheetController::usage).
     *
     * Refuses two things, both ValidationException so the caller reports them as
     * field errors: a sheet belonging to another customer, and a sheet held by an
     * open signing round. See the inline comments for why each matters.
     *
     * @return array{establishment: ?SplitSheetEstablishment, recipients: RecipientSet}
     */
    public function amend(SplitSheet $sheet, int $profileId, array $roster, string $reason, User $admin): array
    {
        [$establishment, $recipients, $invited] = DB::transaction(function () use ($sheet, $profileId, $roster, $reason, $admin) {
            // Locked for the whole change: syncMembers() is a delete-then-insert,
            // and every other write in this domain takes the same lock
            // (SigningService, ReviewService, PublishingService).
            $sheet = SplitSheet::with('members')->whereKey($sheet->id)->lockForUpdate()->firstOrFail();

            if (! $this->isReachableBy($sheet, $profileId)) {
                throw ValidationException::withMessages([
                    'split_sheet_id' => [__('That split sheet is not available to this customer.')],
                ]);
            }

            // A non-established sheet held by a signing round is edited through the
            // inline roster editor (replaceRoster), not through amend. Established
            // sheets are never locked, so this only refuses the in-flight case.
            if ($sheet->state !== 'established' && $sheet->lock_reason) {
                throw ValidationException::withMessages([
                    'split_sheet_id' => [__('This sheet is in a signing round. Edit the roster directly instead.')],
                ]);
            }

            // email, role and the rest join the captured BEFORE: the history line
            // only needs a name and a share, but the diff is keyed on the email
            // and a removal has to be addressable.
            $before = $sheet->members->map(fn (Member $m) => [
                'name' => $m->name, 'email' => $m->email, 'role' => $m->role, 'share' => (float) $m->share,
                'ktp_num' => $m->ktp_num, 'phone' => $m->phone, 'publisher' => $m->publisher, 'lmk' => $m->lmk,
            ])->all();

            // Read before syncMembers(), which can move the state.
            $wasEstablished = $sheet->state === 'established';

            $this->syncMembers($sheet, $roster);
            $sheet->load('members');

            // Keep every in-flight round in step with the sheet so approval cannot
            // overwrite this edit (a non-established sheet re-syncs from the round).
            $rounds = SigningRound::query()
                ->where('split_sheet_id', $sheet->id)
                ->whereIn('status', ['open', 'completed'])
                ->lockForUpdate()
                ->get();

            $invited = [];

            foreach ($rounds as $round) {
                $invited = array_merge($invited, $this->signing->replaceRoster($round, $roster, $admin));
            }

            // What actually moved. Computed before the evidence row, because the
            // row is only warranted when something did.
            $diff = RosterDiff::between($before, $sheet->members);

            // Only an ESTABLISHED sheet gets an amendment row: that is the case
            // where a signed agreement is being diverged from. An open/ready sheet
            // is still being formed — a plain change with a history line, not an
            // amendment.
            //
            // And only when the roster MOVED. An admin opening the form and
            // pressing Save without touching anything used to append a permanent
            // kind:amended row, carrying a mandatory ten-character reason, for an
            // amendment that did not happen. A no-op is not an amendment, and the
            // history line still records that the save occurred.
            $establishment = null;
            if ($sheet->state === 'established' && ! $diff->isEmpty()) {
                $establishment = SplitSheetEstablishment::create([
                    'split_sheet_id' => $sheet->id,
                    // No originating request, no round. Both are nullable historical
                    // references, not FKs. Their absence is also what tells
                    // SignatureResolver this row owns no signatures.
                    'publishing_id' => null,
                    'signing_round_id' => null,
                    'kind' => 'amended',
                    'established_by' => $admin->id,
                    'established_at' => now(),
                    'reason' => $reason,
                    // No signature_file_id and no accepted_at: nobody signed this roster.
                    'roster' => $sheet->members->map(fn (Member $m) => [
                        'name' => $m->name, 'email' => $m->email, 'role' => $m->role,
                        'share' => (float) $m->share, 'ktp_num' => $m->ktp_num,
                        'phone' => $m->phone, 'publisher' => $m->publisher, 'lmk' => $m->lmk,
                    ])->all(),
                ]);
            }

            // Notification follows the evidence row exactly: if it writes
            // evidence, it notifies. A ready sheet is still being formed, so
            // nobody agreed to anything and there is nobody to tell.
            $requests = Publishing::with('requestor.user')->where('split_sheet_id', $sheet->id)->get();

            $recipients = ($wasEstablished && ! $diff->isEmpty())
                ? $this->notifier->resolveForSheet($diff, $sheet, $reason, $requests)->withInvited(count($invited))
                : new RecipientSet(invited: count($invited));

            $message = $this->amendmentMessage($before, $sheet->members, $reason, $recipients);

            foreach ($requests as $publishing) {
                $this->history->record($publishing, 'adminAmendSplitSheet', $message);
            }

            Log::info('Admin amended a split sheet.', [
                'split_sheet_id' => $sheet->id,
                'state' => $sheet->state,
                'admin_id' => $admin->id,
                'establishment_id' => $establishment?->id,
                'notified' => $recipients->songwriters + $recipients->owners,
            ]);

            return [$establishment, $recipients, $invited];
        });

        // After the commit, never inside it: a rolled back amendment must
        // announce nothing, and replaceRoster()'s own transaction is only a
        // savepoint when it runs under this one.
        //
        // Swallowed deliberately. The amendment is COMMITTED by the time we get
        // here, so letting a queue or mail failure escape would reach the
        // controller's catch and report "Failed to amend the split sheet." for a
        // change that succeeded — and the admin would do it again, writing a
        // second kind:amended row and a duplicate history line on every affected
        // request. Delivery is not part of the write, which is also why the
        // history line says "queued" rather than "sent".
        try {
            $this->notifier->dispatch($recipients);
            $this->notifier->inviteAdded($invited);
        } catch (\Throwable $e) {
            Log::error('Split sheet amended, but its notifications could not be queued.', [
                'split_sheet_id' => $sheet->id,
                'songwriters' => $recipients->songwriters,
                'owners' => $recipients->owners,
                'message' => $e->getMessage(),
            ]);
        }

        return ['establishment' => $establishment, 'recipients' => $recipients];
    }

    /**
     * Requests this sheet decides the split for.
     *
     * Shown before an amendment is saved: a one-request correction can silently
     * reprice several.
     *
     * @return array<int, array{id:int,title:?string,status:string}>
     */
    public function usage(SplitSheet $sheet): array
    {
        return Publishing::where('split_sheet_id', $sheet->id)
            ->get(['id', 'title', 'status'])
            ->map(fn ($p) => [
                'id' => (int) $p->id,
                'title' => $p->title,
                'status' => (string) $p->status,
            ])
            ->all();
    }

    /**
     * Who an amendment WOULD reach, without performing it.
     *
     * Exists so the confirmation step and the save cannot disagree: both call
     * RosterChangeNotifier::resolveForSheet(), which is why that method is
     * read-only. A client-side diff would put the dedup rule in a second place,
     * which is the mistake this domain keeps repeating.
     *
     * The one honest difference from the real thing: `after` comes from the
     * draft payload rather than from reloaded Member rows. syncMembers() stores
     * what it is given, so the two agree for every field this diff reads.
     *
     * Returns WHY the set is empty, not just that it is. "0 people will be
     * emailed" is true for a sheet nobody has agreed to and true for a save that
     * changes nothing, and on screen both read as a broken counter unless the
     * panel can say which one it is.
     *
     * @return array{recipients: RecipientSet, state: string}
     */
    public function previewRecipients(SplitSheet $sheet, array $roster, ?string $reason = null): array
    {
        $sheet->loadMissing('members');

        if ($sheet->state !== 'established') {
            return ['recipients' => new RecipientSet(), 'state' => 'not_established'];
        }

        $before = $sheet->members->map(fn (Member $m) => [
            'name' => $m->name, 'email' => $m->email, 'role' => $m->role, 'share' => (float) $m->share,
            'ktp_num' => $m->ktp_num, 'phone' => $m->phone, 'publisher' => $m->publisher, 'lmk' => $m->lmk,
        ])->all();

        $diff = RosterDiff::between($before, $roster);

        if ($diff->isEmpty()) {
            return ['recipients' => new RecipientSet(), 'state' => 'unchanged'];
        }

        return [
            'recipients' => $this->notifier->resolveForSheet(
                $diff,
                $sheet,
                $reason,
                Publishing::with('requestor.user')->where('split_sheet_id', $sheet->id)->get(),
            ),
            'state' => 'ok',
        ];
    }

    /** Before → after, as plain text for publishing_histories.message. */
    protected function amendmentMessage(array $before, $after, string $reason, RecipientSet $recipients): string
    {
        return sprintf(
            "Split sheet amended by admin.\nBefore: %s\nAfter: %s\nReason: %s\n%s",
            ShareHelper::rosterLine($before),
            ShareHelper::rosterLine(
                $after->map(fn (Member $m) => ['name' => $m->name, 'share' => $m->share])->all(),
            ),
            $reason,
            $recipients->summary(),
        );
    }
}
