<?php

namespace App\V2\Domains\Publishing\Controllers;

use App\Http\Controllers\Controller;
use App\Services\FileService;
use App\Services\FileStreamer;
use App\V2\Domains\Publishing\Models\Signee;
use App\V2\Domains\Publishing\Services\SignatureResolver;
use App\V2\Domains\Publishing\Services\SigningService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/** Guest signing page for v2 requests. The token in the link is the credential. */
class SignController extends Controller
{
    private const EMPTY_CANVAS = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    public function __construct(
        private readonly SigningService $signing,
        private readonly FileStreamer $streamer,
    ) {
    }

    public function show(string $token)
    {
        $signee = $this->signee($token);

        return view('guest.sign.publishing.sign-v2', ['signee' => $signee, 'token' => $token]);
    }

    /** The signee's own signature. The token is the only input, so no other file is reachable. */
    public function signature(Request $request, string $token, SignatureResolver $signatures)
    {
        $signee = $this->signee($token);

        // Once a request is approved the signature is re-owned to the sheet's
        // establishment record, so it can outlive a later delete of the request
        // (ReviewService::recordEstablishment). It is no longer reachable through
        // the signee's morphOne. The resolver covers both cases; the detail pages
        // call the same service.
        $round = $signee->round?->load('signees.signature');

        $file = $signee->signature
            ?? ($round ? ($signatures->forRound($round)[(int) $signee->id] ?? null) : null);

        abort_unless($file, 404);

        return $this->streamer->stream($file, $request->boolean('dl'));
    }

    public function approve(Request $request, string $token)
    {
        // accept_terms is no longer collected from the guest — the post-term terms
        // bind the requestor, not the signing songwriter. SigningService still
        // records acceptance, since drawing a signature is the act of accepting.
        $request->validate([
            'signature' => 'nullable|string',
            'upload-signature' => 'nullable|file|mimes:jpeg,png,jpg|max:2048',
        ]);

        $signee = $this->signee($token);
        $drawn = $request->input('signature');
        $upload = $request->file('upload-signature');

        if ((empty($drawn) || $drawn === self::EMPTY_CANVAS) && ! $upload) {
            return back()->withErrors('Please draw a signature or upload a signature file to approve the contract.');
        }

        try {
            FileService::store($upload ?? $drawn, $signee, $signee->publishing->requestor, 'signature', 'files');
            $this->signing->approve($signee, true);
            Log::info('Signee approved a v2 publishing request.', ['signee_id' => $signee->id]);
        } catch (\Throwable $th) {
            Log::error('Signee failed to approve a v2 publishing request.', ['signee_id' => $signee->id, 'message' => $th->getMessage()]);
            return back()->withErrors(error_message($th));
        }

        return back()->with('success', 'Request approved.');
    }

    public function reject(Request $request, string $token)
    {
        $request->validate(['reason' => 'required|string|max:2000']);
        $signee = $this->signee($token);

        try {
            $this->signing->reject($signee, $request->input('reason'));
            Log::info('Signee rejected a v2 publishing request.', ['signee_id' => $signee->id]);
        } catch (\Throwable $th) {
            Log::error('Signee failed to reject a v2 publishing request.', ['signee_id' => $signee->id, 'message' => $th->getMessage()]);
            return back()->withErrors(error_message($th));
        }

        return back()->with('success', 'Request rejected.');
    }

    protected function signee(string $token): Signee
    {
        $signee = Signee::where('token', $token)->whereNotNull('signing_round_id')->first();
        abort_unless($signee, redirect()->route('sign.invalid'));

        return $signee;
    }
}
