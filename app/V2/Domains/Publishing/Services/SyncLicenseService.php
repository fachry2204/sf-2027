<?php

namespace App\V2\Domains\Publishing\Services;

use App\Models\User\Profile;
use App\Models\User\User;
use App\V2\Domains\Publishing\Models\Publishing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * One synchronization licensing type per requester, kept on the profile and
 * copied to every request. Once any request is approved (completed) the type
 * is fixed.
 */
class SyncLicenseService
{
    public const TYPES = ['exclusive', 'non-exclusive'];

    public function isLocked(int $profileId): bool
    {
        return Publishing::where('profileid', $profileId)->where('status', 'completed')->exists();
    }

    /** Returns how many requests were updated. */
    public function switch(Publishing $publishing, string $type, User $admin): int
    {
        [$from, $updated] = DB::transaction(function () use ($publishing, $type) {
            $profile = Profile::whereKey($publishing->profileid)->lockForUpdate()->firstOrFail();
            $current = Publishing::whereKey($publishing->id)->lockForUpdate()->firstOrFail();

            if ($current->status !== 'review') {
                throw ValidationException::withMessages(['sync_license_type' => [__('Only a request under review can be switched.')]]);
            }
            if ($this->isLocked((int) $profile->id)) {
                throw ValidationException::withMessages(['sync_license_type' => [__('This requester already has an approved request, so their synchronization type is locked.')]]);
            }
            if ($current->sync_license_type === $type) {
                throw ValidationException::withMessages(['sync_license_type' => [__('This request already uses that synchronization type.')]]);
            }

            $from = $profile->sync_license_type ?? 'exclusive';
            $profile->sync_license_type = $type;
            $profile->save();

            $updated = Publishing::where('profileid', $profile->id)
                ->whereNotIn('status', ['completed', 'cancelled'])
                ->update(['sync_license_type' => $type]);

            return [$from, $updated];
        });

        Log::info('Admin switched synchronization licensing type.', [
            'admin_id' => $admin->id,
            'profile_id' => $publishing->profileid,
            'publishing_id' => $publishing->id,
            'from' => $from,
            'to' => $type,
            'requests_updated' => $updated,
        ]);

        return $updated;
    }
}
