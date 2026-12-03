<?php

namespace App\V2\Domains\Aggregator\Policies;

use App\Models\User\User;
use App\V2\Domains\Aggregator\Models\Release;

class AggregatorPolicy
{
    public function access(User $user)
    {
        // Staff reach the wizard through the admin routes. feature_aggregator is
        // a CUSTOMER entitlement — gating staff on their own profile's copy of it
        // would deny every admin, since most have no aggregator feature at all.
        if ($this->canAssign($user)) {
            return true;
        }

        return current_user()->profile?->feature_aggregator;
    }

    public function manage(User $user, Release $release): bool
    {
        return $this->access($user) && $release->profileid === $user->profile?->id;
    }

    public function view(User $user, Release $release): bool
    {
        if ($user->hasPermission('view-releases-all')) {
            return true;
        }

        return $this->manage($user, $release) && $release->status !== 'draft';
    }

    /**
     * isMutable() is deliberately NOT applied to the staff branch: an admin may
     * edit a record in any status (brainstorm decision 3), which is the point of
     * the admin surface.
     */
    public function edit(User $user, Release $release): bool
    {
        return $user->hasPermission('edit-releases')
            || ($this->manage($user, $release) && $this->isMutable($release));
    }

    public function update(User $user, Release $release): bool
    {
        return $user->hasPermission('edit-releases')
            || ($this->manage($user, $release) && $this->isMutable($release));
    }

    public function delete(User $user, Release $release): bool
    {
        return $user->hasPermission('delete-releases')
            || ($this->manage($user, $release) && $this->isMutable($release));
    }

    public function submit(User $user, Release $release): bool
    {
        return $this->manage($user, $release) && $this->isMutable($release);
    }

    public function review(User $user, Release $release): bool
    {
        return $this->canManageStatus($user);
    }

    public function upload(User $user, Release $release): bool
    {
        return $this->canManageStatus($user);
    }

    public function verify(User $user, Release $release): bool
    {
        return $this->canManageStatus($user);
    }

    public function reject(User $user, Release $release): bool
    {
        return $this->canManageStatus($user);
    }

    public function accept(User $user, Release $release): bool
    {
        return $this->canManageStatus($user);
    }

    protected function isMutable(Release $release): bool
    {
        return in_array($release->status, ['draft', 'rejected'], true);
    }

    protected function canManageStatus(User $user): bool
    {
        return $user->hasPermission('manage-releases-status');
    }

    /** May this user put a release in someone else's name? */
    protected function canAssign(User $user): bool
    {
        return $user->hasPermission('create-releases') || $user->hasPermission('edit-releases');
    }
}
