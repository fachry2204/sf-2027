<?php

namespace App\V2\Domains\Aggregator\Services;

use App\Models\User\User;
use App\V2\Domains\Common\Services\AdminScope;
use App\V2\Domains\Common\Services\ProfileOptionService;
use App\V2\Domains\Aggregator\Models\Release;

/**
 * Bootstrap payload for the release wizard.
 *
 * Split out of ReleaseService, which had grown to 767 lines across four
 * unrelated jobs — form bootstrap, persistence, serialization and admin
 * lifecycle.
 *
 * Capabilities are keyed on PERMISSIONS, not on staff identity. The previous
 * check was `$user->is_admin`, which means "holds at least one role" — so a
 * staff member with only view-reporting was handed canSelectProfile,
 * canSetStatus and canSetAggregator, plus the full profile list. Every other
 * admin surface in this app gates on create-releases / edit-releases /
 * manage-releases-status, and now so does this one.
 */
class ReleaseFormService
{
    public function __construct(
        private readonly ReleaseService $releases,
        private readonly ProfileOptionService $profiles,
        private readonly AdminScope $scope,
    ) {
    }

    public function getForm(?int $id = null): array
    {
        $user = current_user();
        $profile = $user->profile;
        // Admin behaviour only on the admin surface. A staff member editing their
        // OWN release through the customer pages is a customer here.
        $isAdmin = $this->canAssign($user);

        $releaseData = null;
        $ownerId = null;
        if ($id) {
            $query = Release::query();
            if (! $isAdmin) {
                $query->ownedBy($profile->id);
            }
            $release = $query->with('tracks')->findOrFail($id);
            $releaseData = $this->releases->serializeRelease($release);
            $ownerId = (int) $release->profileid;
        }

        return [
            'success' => true,
            'scope' => $isAdmin ? 'admin' : 'customer',
            'capabilities' => $this->capabilities($user),
            'currentUser' => $this->currentUser($user, $profile),
            'options' => $this->options($user, $ownerId),
            'release' => $releaseData,
        ];
    }

    public function capabilities(User $user): array
    {
        return [
            'canSelectProfile' => $this->canAssign($user),
            'canEditNote' => false,
            'canSetStatus' => $this->scope->allows('manage-releases-status'),
            'canSetAggregator' => $this->scope->allows('manage-releases-status'),
            'songwriterVariant' => $this->canAssign($user) ? 'picker' : 'freeform',
        ];
    }

    public function currentUser(User $user, $profile): array
    {
        return [
            'id' => $user->id,
            'full_name' => $user->full_name,
            'email' => $user->email,
            'ktp_num' => $profile->ktp_num ?? '',
            'phone' => $profile->phone ?? '',
        ];
    }

    public function options(User $user, ?int $ownerId = null): array
    {
        return [
            'aggregators' => $user->hasPermission('manage-releases-status')
                ? array_values(\App\Support\Aggregators::all())
                : [],
            // A first page only; typing in the picker hits session.v2.admin.profiles.
            'profiles' => $this->canAssign($user) ? $this->profiles->firstPage($ownerId) : [],
        ];
    }

    /**
     * May this user put a record in someone else's name?
     *
     * Both halves matter: the admin surface must be serving this request, and
     * the caller must hold the permission. A staff member using the customer
     * pages is a customer, whatever they are allowed to do elsewhere.
     */
    protected function canAssign(User $user): bool
    {
        return $this->scope->allows('create-releases', 'edit-releases');
    }
}
