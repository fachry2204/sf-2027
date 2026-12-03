<?php

namespace App\V2\Domains\Publishing\Services;

use App\Exceptions\Publishing\InvalidApprovalStatusException;
use App\Models\User\User;
use App\Notifications\Admin\Publishing\Completed as AdminCompletedNotification;
use App\Notifications\Admin\Publishing\Rejected as AdminRejectedNotification;
use App\Notifications\Customer\Publishing\Approved as CustomerApprovedNotification;
use App\Notifications\Customer\Publishing\Completed as CustomerCompletedNotification;
use App\Notifications\Customer\Publishing\Rejected as CustomerRejectedNotification;
use App\V2\Domains\Publishing\Models\Publishing;
use App\V2\Domains\Publishing\Models\Signee;
use App\V2\Domains\Publishing\Models\SigningRound;
use App\V2\Domains\Publishing\Models\SplitSheet;
use App\V2\Domains\Publishing\Notifications\GuestCompleted;
use App\V2\Domains\Publishing\Notifications\GuestRejected;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SigningService
{
    /**
     * Record acceptance.
     *
     * `$actor` is set only when STAFF recorded this signature for the songwriter.
     * The row then carries who did it and why, and that attribution travels into
     * the establishment roster at approval — so an amended or deleted request can
     * never leave an agreement that silently claims the songwriter signed it.
     *
     * An overdue round is still signable on the actor path. Recovering a round
     * that expired before a songwriter got to it is the main reason this exists;
     * refusing it would send staff back to the guest link, which is what this
     * replaces.
     */
    public function approve(Signee $signee, bool $acceptTerms, ?User $actor = null, ?string $reason = null): void
    {
        $this->assertOpen($signee, allowOverdue: $actor !== null, allowCompleted: true);

        $outcome = DB::transaction(function () use ($signee, $acceptTerms, $actor, $reason) {
            $attributes = [
                'status' => 'accepted',
                'accept_terms' => $acceptTerms,
                'accepted_at' => now(),
            ];

            if ($actor) {
                $attributes['signed_by_user_id'] = $actor->id;
                $attributes['signed_on_behalf_reason'] = $reason;
            }

            $signee->forceFill($attributes)->save();

            $round = SigningRound::whereKey($signee->signing_round_id)->lockForUpdate()->firstOrFail();
            if ($round->signees()->where('status', 'pending')->exists()) {
                return 'pending';
            }

            // A late addition to an already-completed round: accept them, but do
            // not re-complete or re-notify — the round was done before they arrived.
            if ($round->status === 'completed') {
                return 'late';
            }

            $this->complete($round);
            return 'completed';
        });

        $publishing = $signee->publishing->fresh(['signees', 'requestor.user']);
        Notification::send($publishing->requestor->user, new CustomerApprovedNotification($signee));

        if ($outcome === 'completed') {
            Notification::send(User::getByNotificationCategory('publishing'), new AdminCompletedNotification($publishing));
            Notification::send($publishing->requestor->user, new CustomerCompletedNotification($publishing));
            foreach ($publishing->signees as $s) {
                $s->sendNotification(new GuestCompleted($s));
            }
        }
    }

    /**
     * Staff correction of the roster a round is signing, or has signed.
     *
     * Matched by email, the only stable identity the form sends: ids are not in
     * the payload and the name is often the thing being corrected. An email that
     * disappears is a removal; a new one is an addition.
     *
     * Signatures are NOT invalidated and no round is reopened. A signee who had
     * already accepted and whose terms changed is stamped instead, so approval
     * can record that the roster it freezes is not quite the one that was signed.
     *
     * Notification is the CALLER's job, not this method's: it runs inside the
     * caller's transaction, where its own DB::transaction() is only a savepoint,
     * so anything sent here would go out for a change that may still roll back.
     * The signees it creates are returned for exactly that reason — they need a
     * signing invitation once the caller commits.
     *
     * @param  array<int, array<string, mixed>>  $roster
     * @return array<int, Signee>  Signees created by this call.
     */
    public function replaceRoster(SigningRound $round, array $roster, User $admin): array
    {
        // Emptying a round is not an edit. Validation normally catches it — above
        // draft the inherited rules require songwriters|min:1 — but the tier is
        // chosen by the PAYLOAD's status while this path is chosen by the
        // RECORD's, so a save carrying status:draft against a pending request
        // arrives here with an empty list and would delete everyone.
        if ($roster === []) {
            throw ValidationException::withMessages([
                'songwriters' => [__('A signing round cannot be left with no songwriters.')],
            ]);
        }

        return DB::transaction(function () use ($round, $roster, $admin) {
            $added = [];

            $existing = $round->signees()->with('signature')->get()->keyBy(
                fn (Signee $s) => strtolower(trim((string) $s->email))
            );

            $profileId = Publishing::whereKey($round->publishing_id)->value('profileid');
            $seen = [];

            foreach ($roster as $entry) {
                $email = strtolower(trim((string) ($entry['email'] ?? '')));

                if ($email === '') {
                    continue;
                }

                $seen[$email] = true;
                $signee = $existing->get($email);

                $attributes = [
                    'full_name' => $entry['name'] ?? null,
                    'email' => $entry['email'] ?? null,
                    'role' => $entry['role'] ?? 'author',
                    'share' => round((float) ($entry['share'] ?? 0), 3),
                    'ktp_num' => $entry['ktp_num'] ?? null,
                    'phone' => $entry['phone'] ?? null,
                    'publisher' => $entry['publisher'] ?? null,
                    'lmk' => $entry['lmk'] ?? null,
                ];

                if (! $signee) {
                    // A new name joins unsigned, with a live token of its own.
                    $signee = new Signee($attributes + [
                        'signing_round_id' => $round->id,
                        'token' => (string) Str::uuid(),
                        'profileid' => $profileId,
                        'status' => 'pending',
                        'accept_terms' => false,
                    ]);
                    $signee->publishingid = $round->publishing_id;
                    $signee->save();

                    $added[] = $signee;

                    continue;
                }

                // Only a change to what they agreed to counts. Correcting a phone
                // number or a publisher does not make their signature stale.
                //
                // share is compared NUMERICALLY: the column is decimal(5,2), so it
                // reads back as "50.000" while the payload sends 50.0 — as strings
                // those differ, and every save would have looked like a change.
                $changed = (string) $signee->full_name !== (string) $attributes['full_name']
                    || (string) $signee->role !== (string) $attributes['role']
                    || abs((float) $signee->share - (float) $attributes['share']) > 0.0001;

                if ($changed && $signee->status === 'accepted') {
                    $attributes['edited_after_signing_at'] = now();
                }

                $signee->forceFill($attributes)->save();
            }

            // Anyone dropped goes — and their signature file with them, EXPLICITLY.
            // A morph has no foreign key, so nothing cascades it; leaving it would
            // strand a signature image, which is personal data under DI-1, owned by
            // a row that no longer exists. PublishingDeletionService does the same
            // thing for the same reason.
            //
            // allowingRosterDeletion() is the model's named door for this: a bare
            // delete() is refused.
            foreach ($existing as $email => $signee) {
                if (isset($seen[$email])) {
                    continue;
                }

                $signee->signature?->delete();
                Signee::allowingRosterDeletion(fn () => $signee->delete());
            }

            Log::info('Admin replaced a signing round roster.', [
                'round_id' => $round->id,
                'publishing_id' => $round->publishing_id,
                'admin_id' => $admin->id,
                'added' => count($added),
            ]);

            return $added;
        });
    }

    public function reject(Signee $signee, string $reason): void
    {
        $this->assertOpen($signee);

        DB::transaction(function () use ($signee, $reason) {
            $signee->forceFill(['status' => 'rejected'])->save();
            $this->close($signee->publishing, 'rejected', $signee, $reason);
        });

        $publishing = $signee->publishing->fresh(['signees', 'requestor.user']);
        Notification::send(User::getByNotificationCategory('publishing'), new AdminRejectedNotification($publishing));
        Notification::send($publishing->requestor, new CustomerRejectedNotification($publishing));
        foreach ($publishing->signees as $s) {
            $s->sendNotification(new GuestRejected($s));
        }
    }

    /**
     * Everyone signed: the round is done and the request waits for the admin.
     * The sheet stays locked and unchanged until ReviewService approves or rejects.
     */
    public function complete(SigningRound $round): void
    {
        $round->forceFill(['status' => 'completed', 'closed_at' => now()])->save();

        $publishing = Publishing::findOrFail($round->publishing_id);
        $publishing->forceFill(['status' => 'review', 'finished_at' => now()])->save();

        Log::info('Signing round completed.', [
            'round_id' => $round->id,
            'publishing_id' => $publishing->id,
        ]);
    }

    /**
     * End the current round without establishing the sheet (reject, cancel,
     * expire): pending signees are closed out and the sheet is unlocked.
     */
    /**
     * Close the current round without ending the request.
     *
     * close() is a TERMINAL operation — it writes its status to the publishing row
     * and stamps finished_at. Restarting signing needs the opposite: the round and
     * its tokens die, the request lives on. Pending signees move to 'cancelled' so
     * their links stop resolving, and the sheet lock is released so submit() can
     * take it again for the new round.
     */
    public function abandonRound(Publishing $publishing): void
    {
        $round = $publishing->currentRound()->lockForUpdate()->first();

        if (! $round) {
            return;
        }

        $round->signees()->where('status', 'pending')->update(['status' => 'cancelled']);

        $round->forceFill(['status' => 'cancelled', 'closed_at' => now()])->save();

        if ($round->split_sheet_id) {
            SplitSheet::whereKey($round->split_sheet_id)->update(['lock_reason' => null]);
        }

        Log::info('Signing round abandoned for restart.', [
            'round_id' => $round->id,
            'publishing_id' => $publishing->id,
        ]);
    }

    public function close(Publishing $publishing, string $status, ?Signee $rejector = null, ?string $reason = null): void
    {
        $round = $publishing->currentRound()->lockForUpdate()->first();

        $signeeStatus = $status === 'expired' ? 'expired' : 'cancelled';
        $round?->signees()->where('status', 'pending')->update(['status' => $signeeStatus]);
        $round?->forceFill([
            'status' => $status,
            'closed_at' => now(),
            'rejected_by_signee_id' => $rejector?->id,
            'reason' => $reason,
        ])->save();

        if ($round?->split_sheet_id) {
            SplitSheet::whereKey($round->split_sheet_id)->update(['lock_reason' => null]);
        }

        $publishing->forceFill([
            'status' => $status,
            'reason' => $reason,
            'rejectorid' => $rejector?->id,
            'finished_at' => now(),
        ])->save();

        Log::info('Signing round closed.', [
            'round_id' => $round?->id,
            'publishing_id' => $publishing->id,
            'status' => $status,
        ]);
    }

    /**
     * `$allowOverdue` is the staff path only. A round that lapsed before a
     * songwriter got to it is the main case sign-on-behalf exists for; refusing
     * it would leave staff with no route at all.
     */
    protected function assertOpen(Signee $signee, bool $allowOverdue = false, bool $allowCompleted = false): void
    {
        $round = $signee->round;

        $statuses = $allowCompleted ? ['open', 'completed'] : ['open'];

        if (! $round || ! in_array($round->status, $statuses, true) || $signee->status !== 'pending') {
            throw new InvalidApprovalStatusException();
        }

        if ($round->status === 'open' && ! $allowOverdue && $round->due_date->lt(today())) {
            throw new InvalidApprovalStatusException();
        }
    }
}
