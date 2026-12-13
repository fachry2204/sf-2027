<?php

namespace App\Http\Controllers;

use App\Services\CsInbox;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Incoming WhatsApp messages from MPWA. The secret in the URL is the only credential MPWA can send. */
class MpwaWebhookController extends Controller
{
    public function __invoke(Request $request, CsInbox $inbox, string $secret): JsonResponse
    {
        $expected = CsInbox::webhookSecret();
        abort_unless($expected && hash_equals($expected, $secret), 404);

        $message = $inbox->receive($request->all());

        return response()->json(['status' => true, 'stored' => (bool) $message]);
    }
}
