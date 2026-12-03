<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use App\Http\Requests\LocaleRequest;
use Illuminate\Http\RedirectResponse;

class LocaleController extends Controller
{
    /** "Remember until changed": five years, in minutes. */
    private const LIFETIME = 60 * 24 * 365 * 5;

    public function update(LocaleRequest $request): RedirectResponse
    {
        return back()->withCookie(
            cookie(SetLocale::COOKIE, $request->validated('locale'), self::LIFETIME)
        );
    }
}
