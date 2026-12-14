<?php

namespace App\Http\Controllers;

use App\Models\Cs\Conversation;
use App\Services\CsInbox;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** The artist's side of the web chat. Only ever the signed-in account's own conversation. */
class SupportChatController extends Controller
{
    public function index(): View
    {
        $profile = current_user()->profile;
        $status = fn (?string $s) => config("release-status.$s.0") ?? Str::headline((string) $s);
        $text = fn (string $head, array $lines) => implode("\n", [$head, ...array_map(
            fn ($k, $v) => "$k: $v", array_keys(array_filter($lines)), array_filter($lines))]);

        return view('customer.support', [
            'messages' => $this->messages(),
            'attach' => [
                __('My releases') => $profile?->releases()->latest('id')->limit(30)->get()->map(fn ($r) => [
                    'title' => $r->title,
                    'text' => $text('['.__('Release').' #'.$r->id.']', [__('Title') => $r->title, 'UPC' => $r->upc, 'Status' => $status($r->status)]),
                ]),
                __('My publishing') => $profile?->publishings()->latest('id')->limit(30)->get()->map(fn ($p) => [
                    'title' => $p->title,
                    'text' => $text('['.__('Publishing').' #'.$p->id.']', [__('Title') => $p->title, 'ISRC' => $p->isrc, 'ISWC' => $p->iswc, 'Status' => $status($p->status)]),
                ]),
            ],
        ]);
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
