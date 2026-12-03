<?php

namespace App\V2\Domains\Publishing\Services;

use App\Models\User\Profile;
use App\Models\User\User;
use RuntimeException;

/**
 * Whose eyes a publishing record is judged through.
 *
 * Customer scope answers "the caller". Admin scope answers "the request's
 * owner" — staff act through the customer, not as themselves. Every visibility
 * and validation rule reads the same answer, which is what stops the customer
 * and admin rule sets drifting apart the way listForUser/listForProfile did:
 * the admin copy had no membership branch, so staff were held to a stricter
 * rule than the customer whose request it was, and a co-writer's request could
 * not be saved by admin at all.
 *
 * In customer scope the two coincide: forProfile() on the caller's own profile
 * returns the caller. So callers do not branch on scope — they always ask for
 * the owner.
 */
class SubjectResolver
{
    /** @var array<int, User> */
    private array $cache = [];

    public function forProfile(int $profileId): User
    {
        if (isset($this->cache[$profileId])) {
            return $this->cache[$profileId];
        }

        $profile = Profile::with('user')->findOrFail($profileId);

        // A profile without a user is a data fault, not a state to degrade
        // through: falling back to the acting staff member would silently
        // restore the asymmetry this class exists to remove.
        if (! $profile->user) {
            // Internal fault, logged not shown: stays English.
            throw new RuntimeException("Profile {$profileId} has no user; cannot resolve a subject.");
        }

        return $this->cache[$profileId] = $profile->user;
    }
}
