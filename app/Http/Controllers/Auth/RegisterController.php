<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;

use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Auth\RegistersUsers;
use Illuminate\Http\Request;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File as FileFacade;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

use App\Models\User\Profile;
use App\Models\User\User;
use App\Models\File;

use App\Notifications\Admin\User\Registered as AdminUserRegistered;

use App\Services\FileService;

use App\Http\Requests\RegisterRequest;

class RegisterController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Register Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles the registration of new users as well as their
    | validation and creation. By default this controller uses a trait to
    | provide this functionality without requiring any additional code.
    |
    */

    use RegistersUsers;

    protected $redirectTo = '/';

    public function __construct()
    {
        $this->middleware('guest')->except('tnc'); // the terms are linked from the public footer
    }

    public function tnc()
    {
        return view('legal', app(\App\Services\LandingSettings::class)->legalPage('terms'));
    }

    /** Early warning for the wizard; register() repeats the same check. */
    public function checkIdentity(Request $request)
    {
        $data = $request->validate([
            'registrationtype'  => 'required|in:personal,company',
            'email'             => 'nullable|email|max:50',
            'ktp_num'           => 'nullable|string|max:50',
            'npwppersonal_num'  => 'nullable|string|max:50',
            'npwpcompany_num'   => 'nullable|string|max:50',
            'nibcompany_num'    => 'nullable|string|max:50',
        ]);

        $errors = $this->identityErrors($data);
        if (! empty($data['email']) && $this->emailTaken($data['email'])) {
            $errors = ['email' => ['Email ini sudah terdaftar. Silakan masuk atau gunakan email lain.']] + $errors;
        }

        return response()->json(['success' => ! $errors, 'errors' => (object) $errors], $errors ? 422 : 200);
    }

    /** Staff and partner accounts may have no profile; registering must never overwrite their password. */
    private function emailTaken(string $email): bool
    {
        $user = User::where('email', $email)->first();

        return $user && ($user->profile || $user->roles()->exists());
    }

    private function identityErrors(array $data): array
    {
        $type = $data['registrationtype'];

        return Profile::identityDuplicates(
            $type,
            $data['ktp_num'] ?? null,
            $data[$type === 'company' ? 'npwpcompany_num' : 'npwppersonal_num'] ?? null,
            $data['nibcompany_num'] ?? null,
        );
    }

    public function register(RegisterRequest $request)
    {
        try {
            // Additional validation
            try {
                if (!validateSignature($request->signature)) {
                    throw new \Exception('The signature is invalid.');
                }
                if ($this->emailTaken($request->email)) {
                    throw new \Exception('The email address has already been taken.');
                }
            } catch (\Exception $e) {
                // Return if validation fails
                return response()->json([
                    'success' => false,
                    'errors' => [error_message($e)]
                ], 422);
            }

            $duplicates = $this->identityErrors($request->only('registrationtype', 'ktp_num', 'npwppersonal_num', 'npwpcompany_num', 'nibcompany_num'));
            if ($duplicates) {
                return response()->json(['success' => false, 'errors' => $duplicates], 422);
            }

            // Process registration, use transaction
            $registered = null;
            DB::transaction(function () use ($request, &$registered) {

                // Create user 
                $user = User::updateOrCreate(
                    [
                        'email' => $request->email
                    ],
                    [
                        'name' => $request->firstname . ' ' . $request->lastname,
                        'password' => Hash::make($request->password),
                    ]
                );

                // Create profile
                $profile = $user->profile()->create([
                    'firstname' => strtoupper($request->firstname),
                    'lastname' => strtoupper($request->lastname),
                    'phone' => preg_replace('/\D/', '', $request->phone),
                    'ktp_num' => $request->ktp_num,
                    'is_company' => $request->registrationtype === 'company',
                    'companyname' => strtoupper($request->companyname),
                    'address1' => $request->address1,
                    'address2' => $request->address2,
                    'city' => $request->city,
                    'state' => $request->state,

                    'provinceid' => $request->provinceid,
                    'cityid' => $request->cityid,
                    'districtid' => $request->districtid,
                    'villageid' => $request->villageid,

                    'zip' => $request->zip,
                    'country' => $request->country,
                    'bankname' => $request->bankname,
                    'bankbranch' => $request->bankbranch,
                    'accountname' => $request->bankaccountname,
                    'accountnumber' => $request->bankaccountnumber,
                    'feature_aggregator' => 1,
                    'feature_publishing' => $request->registrationtype === 'company' ? 0 : 1,
                    'feature_mcn' => 0,

                    'nibcompany_num' => $request->nibcompany_num,
                    'npwpcompany_num' => $request->npwpcompany_num,
                    'npwppersonal_num' => $request->npwppersonal_num,
                    'position' => $request->position,

                    'status' => 'pending',
                    'reason' => null,
                    'delete_by' => null
                ]);

                // Store documents
                foreach (['ktp', 'nibcompany', 'npwpcompany', 'npwppersonal', 'deed', 'establishment', 'signature'] as $key) {
                    if ($key == 'signature') {
                        FileService::store($request->signature, $profile, $profile, 'signature', 'files');
                    } else if ($request->hasFile($key)) {
                        FileService::store($request->file($key), $profile, $profile, $key, 'files');
                    }
                }

                // Login user
                Auth::login($profile->user);
                $registered = $profile->user;

                // Log
                Log::info('User ' . $profile->user->email . ' has registered as User ID' . $user->id);
            });

            // Notify admins after the transaction commits, so a rollback never alerts them.
            if ($registered) {
                Notification::send(
                    User::getByNotificationCategory('registration'),
                    new AdminUserRegistered($registered)
                );
            }

            // Return on success
            return response()->json([
                'success' => true
            ], 201);
        } catch (\Throwable $th) {
            Log::error($th->getMessage(), ['stack' => $th->getTraceAsString()]);
            return response()->json([
                'success' => false,
                'errors' => error_message($th),
            ], 500);
        }
    }
}