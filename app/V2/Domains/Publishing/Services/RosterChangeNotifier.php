<?php

namespace App\V2\Domains\Publishing\Services;

use App\Models\User\User;
use App\V2\Domains\Publishing\Models\Publishing;
use App\V2\Domains\Publishing\Models\Signee;
use App\V2\Domains\Publishing\Models\SplitSheet;
use App\V2\Domains\Publishing\Notifications\GuestSigning;
use App\V2\Domains\Publishing\Notifications\SplitSheetAmended;
use App\V2\Domains\Publishing\Notifications\SplitSheetRemoved;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Notification as BaseNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * The one answer to "who hears about a roster change, and what do they get".
 *
 * Two paths change a roster people have already agreed to — a sheet amendment
 * (SplitSheetService::amend) and an edit to the roster a signing round is
 * holding (PublishingService::save → SigningService::replaceRoster) — and they
 * must agree about recipients. This domain has already shipped three bugs from
 * one rule living in two places (the split-sheet listing, the track picker, the
 * roster save); SubjectResolver exists because of it. Same discipline here.
 *
 * resolve*() is READ-ONLY and is called inside the writing transaction, so the
 * history line can state how many people will hear. dispatch() is called after
 * the commit. Nothing in this class writes.
 */
class RosterChangeNotifier
{
    /**
     * An established sheet was amended.
     *
     * Recipients: everyone on the new roster, everyone dropped, and the owner of
     * every request the sheet prices — the sheet is shared, so an amendment can
     * reprice a customer who is not a songwriter on it.
     *
     * @param  Collection<int, Publishing>  $requests  Requests pointing at this sheet.
     */
    public function resolveForSheet(RosterDiff $diff, SplitSheet $sheet, ?string $reason, Collection $requests): RecipientSet
    {
        $songs = $requests->pluck('title')->filter()->unique()->values()->all();

        if ($songs === []) {
            $songs = array_values(array_filter([$sheet->title]));
        }

        // Each owner is linked to their own request, so the mail lands somewhere
        // they can act on rather than on a sheet they have no page for.
        $routes = [];
        $owners = [];

        foreach ($requests as $request) {
            $email = strtolower(trim((string) $request->requestor?->user?->email));

            if ($email === '' || isset($routes[$email])) {
                continue;
            }

            $routes[$email] = ['name' => 'v2.publishing.show', 'id' => (int) $request->id];
            $owners[] = $email;
        }

        // notifyAdded: a person added to an established sheet is now bound by it
        // and has nothing else to sign, so the amendment notice is the right one.
        return $this->build($diff, $songs, $reason, $routes, $owners, notifyAdded: true);
    }

    /**
     * The roster a signing round is holding was edited by staff.
     *
     * notifyAdded is FALSE here: someone added mid-round needs a signing link,
     * not a notice about a roster they have never seen. inviteAdded() sends them
     * the invitation instead, and sending both to one person would be noise.
     *
     * $signees is the round's roster AS IT NOW STANDS, passed in rather than
     * re-queried: the caller has just read it to build the diff, and this runs
     * inside the write transaction where the sheet is locked.
     *
     * @param  iterable<int, Signee>  $signees
     */
    public function resolveForRound(RosterDiff $diff, Publishing $publishing, iterable $signees, ?string $reason = null): RecipientSet
    {
        $songs = array_values(array_filter([$publishing->title]));

        $routes = [];
        $owners = [];

        foreach ($signees as $signee) {
            $email = strtolower(trim((string) $signee->email));

            if ($email !== '' && $signee->token) {
                $routes[$email] = ['name' => 'v2.sign.publishing.show', 'id' => $signee->token];
            }
        }

        $ownerEmail = strtolower(trim((string) $publishing->requestor?->user?->email));

        if ($ownerEmail !== '') {
            $owners[] = $ownerEmail;
            // Only when they are not a signee — a signee's own link is better.
            $routes[$ownerEmail] ??= ['name' => 'v2.publishing.show', 'id' => (int) $publishing->id];
        }

        return $this->build($diff, $songs, $reason, $routes, $owners, notifyAdded: false);
    }

    /**
     * @param  array<int, string>  $songs
     * @param  array<string, array{name: string, id: mixed}>  $routes  email => deep link
     * @param  array<int, string>  $owners  Request owners, by email.
     */
    private function build(
        RosterDiff $diff,
        array $songs,
        ?string $reason,
        array $routes,
        array $owners,
        bool $notifyAdded,
    ): RecipientSet {
        $roster = $diff->after();

        $amended = $notifyAdded
            ? $diff->retained() + $diff->added()
            : $diff->retained();

        $removed = $diff->removed();

        // One lookup for every recipient rather than one per recipient. A hit is
        // notified as the User, so the notice also lands in their in-app bell; a
        // miss is an on-demand mail route.
        $addressable = array_values(array_filter(
            array_unique(array_merge(array_keys($amended), array_keys($removed), $owners)),
            fn (string $email) => ! $this->unaddressable($email),
        ));

        $users = $addressable === []
            ? collect()
            : User::whereIn('email', $addressable)->get()
                ->keyBy(fn (User $u) => strtolower(trim((string) $u->email)));

        $envelopes = [];
        $seen = [];
        $skipped = 0;
        $songwriters = 0;
        $ownerCount = 0;

        $add = function (string $email, BaseNotification $notification) use (&$envelopes, &$seen, $users): bool {
            if (isset($seen[$email])) {
                return false;
            }

            $seen[$email] = true;
            $envelopes[] = [
                'notifiable' => $users->get($email) ?? (new AnonymousNotifiable)->route('mail', $email),
                'notification' => $notification,
            ];

            return true;
        };

        foreach (array_keys($amended) as $email) {
            if ($this->unaddressable($email)) {
                $skipped++;
                continue;
            }

            if ($add($email, new SplitSheetAmended($songs, $roster, $reason, $routes[$email] ?? null))) {
                $songwriters++;
            }
        }

        foreach (array_keys($removed) as $email) {
            if ($this->unaddressable($email)) {
                $skipped++;
                continue;
            }

            if ($add($email, new SplitSheetRemoved($songs, $reason))) {
                $songwriters++;
            }
        }

        // Last, so a songwriter who also owns a request keeps the songwriter copy
        // — it carries the roster, the owner copy says the same thing with less.
        foreach ($owners as $email) {
            if ($this->unaddressable($email)) {
                $skipped++;
                continue;
            }

            if ($add($email, new SplitSheetAmended($songs, $roster, $reason, $routes[$email] ?? null))) {
                $ownerCount++;
            }
        }

        return new RecipientSet($envelopes, $songwriters, $ownerCount, $skipped);
    }

    /** Blank, or the synthetic key RosterDiff gives a member with no email on file. */
    private function unaddressable(string $email): bool
    {
        return $email === '' || str_starts_with($email, "\0");
    }

    /** Called AFTER the writing transaction commits. */
    public function dispatch(RecipientSet $recipients): void
    {
        foreach ($recipients->envelopes as $envelope) {
            Notification::send($envelope['notifiable'], $envelope['notification']);
        }

        if (! $recipients->isEmpty() || $recipients->skipped > 0) {
            Log::info('Roster change notifications queued.', [
                'songwriters' => $recipients->songwriters,
                'owners' => $recipients->owners,
                'skipped' => $recipients->skipped,
                'invited' => $recipients->invited,
            ]);
        }
    }

    /**
     * A signee added to a live round has a working token and, until now, no way
     * of learning it exists: replaceRoster() created the row and sent nothing, so
     * an OPEN round could not complete until an admin noticed and pressed Resend.
     *
     * The invitation is the right message for them, not an amendment notice about
     * a roster they have never seen. On a COMPLETED round they still get it — a
     * late signature is accepted (SigningService::approve, allowCompleted) — and
     * the round is not reopened.
     *
     * @param  iterable<int, Signee>  $signees
     */
    public function inviteAdded(iterable $signees): void
    {
        foreach ($signees as $signee) {
            if (trim((string) $signee->email) === '') {
                continue;
            }

            $signee->sendNotification(new GuestSigning($signee));
        }
    }
}
