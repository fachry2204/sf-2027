<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File as FileFacade;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

use App\Models\Contract;
use App\Models\User\User;

use App\Services\ContractService;
use App\Services\FileService;

use App\Http\Requests\ProfileUpdateRequest;

class ProfileController extends Controller
{

    public function __construct(
        private \App\Services\ProfileRevisionService $profileRevisionService,
        private \App\Services\ProfileService $profileService,
    ) {
    }

    public function edit()
    {
        try  {
            $user = current_user();

            // An account awaiting fixes can edit its own full profile to resubmit.
            if ($user->profile) {

                $identitymap = [
                    'ktp'           => __('Personal ID (KTP) Photo of PIC'),
                    'signature'     => __('Signature'),
                    'npwppersonal'  => __('Personal Tax ID (NPWP) Photo'),
                    'npwpcompany'   => __('Company Tax ID (NPWP) Photo'),
                    'nibcompany'    => __('Company ID (NIB) Photo'),
                    'deed'          => __('Company Deed (Akta Perusahaan) Photo'),
                    'establishment' => __('Company Decree of Establishment (SK Kementerian) Photo')
                ];

                $required = $user->profile->is_company ? ['ktp','signature', 'npwpcompany', 'nibcompany', 'deed', 'establishment'] : ['ktp','signature', 'npwppersonal'];
                $compact = compact('user', 'identitymap', 'required');

                if($user->profile->status == 'needs_revision') {
                    return view('customer.profile-edit', $compact);
                }

                return view('customer.profile', $compact);
            }

            return redirect()->route('login');

        }
        catch (\Throwable $th) {
            Log::error($th->getMessage(), ['stack' => $th->getTraceAsString()]);
            return redirect()->back()->withErrors(error_message($th));
        }
    }

    /**
     * Full-profile self-service edit, enabled only while the account awaits revision.
     */
    public function update(string $id, ProfileUpdateRequest $request)
    {
        try {
            $user = current_user();

            // The shared form posts to /profile/{id}; only ever allow self-editing.
            if ((int) $user->id !== (int) $id) {
                throw new \Exception('You can only update your own profile.');
            }
            if (! $user->profile || $user->profile->status != 'needs_revision') {
                throw new \Exception('Your profile is not currently editable.');
            }

            $this->profileService->applyProfileData(
                $user->profile,
                $request->validated(),
                $request->registrationtype
            );

            Log::info('User ID ' . $user->id . ' updated their profile for re-review.');

            return redirect()->route('profile')->with('success', 'Profile updated. Please review your identity documents if you changed your registration type.');
        }
        catch (\Throwable $th) {
            Log::error($th->getMessage(), ['stack' => $th->getTraceAsString()]);
            return redirect()->back()->withInput()->withErrors(error_message($th));
        }
    }

    /**
     * Send the corrected profile back into the review queue and alert admins.
     */
    public function resubmit(Request $request)
    {
        try {
            $user = current_user();
            $this->profileRevisionService->resubmit($user);

            Log::info('User ID ' . $user->id . ' resubmitted their profile for re-review.');

            return redirect()->route('pending')->with('success', 'Profile submitted for re-review. Our team will verify it shortly.');
        }
        catch (\Throwable $th) {
            Log::error($th->getMessage(), ['stack' => $th->getTraceAsString()]);
            return redirect()->route('profile')->withErrors(error_message($th));
        }
    }

    public function update_identity(Request $request)
    {
        try {
            $user = current_user();

            // Validate request
            $this->validate($request, [
                'file'      => 'required_if:type,in:npwppersonal,ktp,nibcompany,npwpcompany,deed,establishment|file|mimes:jpg,jpeg,png,pdf|max:5120',
                'type'      => 'required|string|in:signature,npwppersonal,ktp,nibcompany,npwpcompany,deed,establishment',
                'signature' => 'required_if:type,signature|nullable',
            ]);

            // Define variables
            $type       = $request->type;
            $newfile    = $request->type == 'signature' ? $request->signature : $request->file('file');
            $profile    = $user->profile;

            // Verified identity is locked; staff can still change it from User Management.
            if ($profile->status === 'verified' && $profile->identities()->where('type', $type)->exists()) {
                return redirect()->back()->withErrors(__('Your account is verified, so this document is locked. Contact the administrator to change it.'));
            }

            // Store file
            $file = FileService::store($newfile, $profile, $profile, $type, 'files');

            Log::info('User ID ' . $user->id . ' updated their identity ' . $type);

            // Redirect back
            return redirect()->back()->with('success', 'Identity document has been updated.');
        }
        catch (\Throwable $th) {
            Log::error($th->getMessage(), ['stack' => $th->getTraceAsString()]);
            return redirect()->back()->withErrors(error_message($th));
        }
    }

    /**
     * The customer's contracts, on their own page.
     *
     * They used to sit at the bottom of My Profile, where a signed agreement
     * was as easy to miss as a form field. Only the features the account holds
     * get a tab, so an aggregator-only user never sees an empty publishing one.
     */
    /**
     * The customer's contracts, on their own page.
     *
     * They used to sit at the bottom of My Profile, where a signed agreement
     * was as easy to miss as a form field. One list, newest first: a customer
     * holds a handful of these, and splitting them by product only asks them
     * to guess which tab their document is behind.
     */
    public function contracts()
    {
        try {
            $user = current_user();

            $contracts = $user->profile->contracts()
                ->whereIn('type', ['aggregator', 'publishing', 'mcn'])
                ->with(['owner', 'file'])
                ->latest()
                ->get();

            return view('customer.contracts', compact('user', 'contracts'));
        }
        catch (\Throwable $th) {
            Log::error($th->getMessage(), ['stack' => $th->getTraceAsString()]);
            return redirect()->back()->withErrors(error_message($th));
        }
    }

    public function retrieve_contract(int $id)
    {
        try {
            // Find contract
            $contract = Contract::where('profileid', current_user()->profile->id)->findOrFail($id);
            $file = $mime = null;

            // Check if contract is uploaded
            if($contract->file) {

                // Get file
                $file = Storage::disk($contract->file->disk)->get($contract->file->identifier);
                $mime = $contract->file->mime_type;
            }
            else {
                // Generate PDF and return. The template follows the contract
                // type: a publishing agreement rendered from the aggregator
                // template would name the wrong counterparty entirely.
                $file = match ($contract->type) {
                    'aggregator'    => ContractService::generateAggregatorPdf($contract, false),
                    'publishing'    => ContractService::generatePublishingContractPdf($contract, false),
                    default         => abort(404, 'This contract has no document to generate.'),
                };
                $mime = 'application/pdf';
            }

            // Return response
            return response($file)
                ->header('Content-Type', $mime)
                ->header('Content-Disposition', 'inline; filename="'.$contract->docnum.'"');

        }
        catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            Log::warning($e->getMessage(), ['stack' => $e->getTraceAsString()]);
            abort(404, error_message($e));
        }
        catch (\Throwable $th) {
            Log::error($th->getMessage(), ['stack' => $th->getTraceAsString()]);
            abort(500, error_message($th));
        }
    }
}
