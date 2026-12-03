<?php

namespace App\Services;

use App\Models\User\Profile;
use App\Models\User\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use App\Notifications\Admin\User\Resubmitted;
use App\Notifications\Customer\Profile\NeedsRevision;
use App\Notifications\Customer\Profile\StatusChanged;

class ProfileRevisionService
{
    /**
     * Flag a profile as needing revision and notify its user.
     */
    public function sendBackForRevision(User $user, array $items, ?string $reason): Profile
    {
        if (! $user->profile) {
            throw new \Exception('User has no profile.');
        }
        if (! in_array($user->profile->status, ['pending', 'needs_revision'])) {
            throw new \Exception('Profile is not in a revisable state.');
        }

        $profile = DB::transaction(function () use ($user, $items, $reason) {
            $profile = $user->profile;
            $profile->status = 'needs_revision';
            $profile->reason = $reason;
            $profile->revision_items = $items;
            $profile->save();

            return $profile;
        });

        $user->notify(new NeedsRevision($profile, $items, $reason));

        return $profile;
    }

    /**
     * Accept the user's resubmission: return to the review queue and notify admins.
     */
    public function resubmit(User $user): Profile
    {
        if (! $user->profile || $user->profile->status != 'needs_revision') {
            throw new \Exception('Profile is not awaiting revision.');
        }

        $profile = DB::transaction(function () use ($user) {
            $profile = $user->profile;
            $profile->status = 'pending';
            $profile->reason = null;
            $profile->revision_items = null;
            $profile->save();

            return $profile;
        });

        StatusChanged::tell($user, StatusChanged::RESUBMITTED);

        Notification::send(
            User::getByNotificationCategory('registration'),
            new Resubmitted($user)
        );

        return $profile;
    }
}