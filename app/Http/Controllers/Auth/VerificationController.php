<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Foundation\Auth\VerifiesEmails;

use App\Http\Middleware\SetLocale;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Log;

class VerificationController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Email Verification Controller
    |--------------------------------------------------------------------------
    |
    | This controller is responsible for handling email verification for any
    | user that recently registered with the application. Emails may also
    | be re-sent if the user didn't receive the original email message.
    |
    */

    use VerifiesEmails;

    /**
     * Where to redirect users after verification.
     *
     * @var string
     */
    protected $redirectTo = '/';

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('signed')->only('verify');
        $this->middleware('throttle:6,1')->only('verify', 'resend');
    }

    
    /**
     * The notice page. Registration fires no mail of its own, so the first visit
     * sends it; once per session, so a refresh or a language change does not.
     */
    public function show(Request $request)
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return redirect($this->redirectPath());
        }

        $mark = $user->getKey() . '|' . $user->getEmailForVerification();
        $sendFailed = false;

        if ($request->session()->get('verification_sent') !== $mark) {
            try {
                $user->sendEmailVerificationNotification();
                $request->session()->put('verification_sent', $mark);
            } catch (\Throwable $e) {
                Log::error('Verification email could not be sent for user ID ' . $user->getKey(), ['error' => $e->getMessage()]);
                $sendFailed = true;
            }
        }

        // This page reads in Indonesian until the visitor picks a language.
        if (!$request->hasCookie(SetLocale::COOKIE)) {
            App::setLocale('id');
        }

        return view('auth.verify', ['email' => $user->getEmailForVerification(), 'sendFailed' => $sendFailed]);
    }
}
