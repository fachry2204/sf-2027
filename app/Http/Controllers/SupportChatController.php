<?php

namespace App\Http\Controllers;

use App\Models\Cs\Conversation;
use App\Services\CsInbox;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The artist's side of the web chat. Only ever the signed-in account's own conversation. */
class SupportChatController extends Controller
{
    public function index(): View
    {
        return view('customer.support', ['messages' => $this->messages()]);
    }

    public function poll(): JsonResponse
    {
        return response()->json(['html' => view('customer._support_messages', ['messages' => $this->messages()])->render()]);
    }

    public function store(Request $request, CsInbox $inbox): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:4000']]);
        $inbox->receiveWeb(current_user(), trim($data['body']));

        return redirect()->route('support.index');
    }

    /** Staff's internal notes ('int') never leave the CRM. */
    private function messages()
    {
        $chat = Conversation::where('phone', 'web:'.current_user()->id)->first();

        return $chat ? $chat->messages()->whereIn('direction', ['in', 'out'])->latest('id')->limit(100)->get()->reverse()->values() : collect();
    }
}
