<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Which side of the application a staff member is looking at: their admin work or their own music.
 * Presentation only: every route keeps its own permission checks.
 */
class Workspace
{
    private const ADMIN = ['admin', 'admin/*', 'v2/admin', 'v2/admin/*'];

    private const ARTIST = ['overview', 'analytics*', 'earnings*', 'settlements*', 'releases*', 'publishing*', 'mcn*', 'v2/releases*', 'v2/publishing*', 'profile/contract*'];

    /** @return array{mode: string, switch: bool, home: string} */
    public static function current(): array
    {
        if (!Gate::check('admin')) {
            return ['mode' => 'artist', 'switch' => false, 'home' => route('home')];
        }

        $request = request();
        // The address decides; pages both sides share (profile, notifications) keep the last one.
        $mode = $request->is(...self::ADMIN) ? 'admin' : ($request->is(...self::ARTIST) ? 'artist' : null);
        if ($mode) {
            $request->session()->put('workspace', $mode);
        }
        $mode ??= $request->session()->get('workspace', 'admin');

        return [
            'mode' => $mode,
            'switch' => $mode === 'artist' || self::hasOwnMusic(),
            'home' => route($mode === 'admin' ? 'admin.home' : 'home'),
        ];
    }

    private static function hasOwnMusic(): bool
    {
        $profile = current_user()->profile;

        return $profile && (DB::table('releases')->where('profileid', $profile->id)->exists()
            || DB::table('publishings')->where('profileid', $profile->id)->exists());
    }
}
