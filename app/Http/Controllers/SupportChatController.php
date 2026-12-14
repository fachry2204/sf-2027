<?php

namespace App\Http\Controllers;

use App\Models\Cs\Conversation;
use App\Notifications\CsReply;
use App\Services\CsInbox;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** The artist's side of the web chat: their own conversations only. */
class SupportChatController extends Controller
{
    public function index(): View
    {
        return view('customer.support-list', ['chats' => $this->mine()->orderByDesc('last_message_at')->paginate(20)]);
    }

    public function create(): View
    {
        return $this->page(null);
    }

    public function show(int $chat): View
    {
        $conversation = $this->find($chat);
        $this->seen($conversation);

        return $this->page($conversation);
    }

    public function poll(int $chat): JsonResponse
    {
        $conversation = $this->find($chat);
        $this->seen($conversation);

        return response()->json([
            'html' => view('customer._support_messages', ['messages' => $this->messages($conversation)])->render(),
            'closed' => $conversation->status === 'done',
            'rate' => $this->canRate($conversation),
        ]);
    }

    public function store(Request $request, CsInbox $inbox, ?int $chat = null): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:4000'], 'reply_to' => ['nullable', 'integer']]);
        $body = trim($data['body']);
        $conversation = $chat ? $this->find($chat) : null;
        // A resolved chat takes nothing but the rating until the artist continues it.
        if ($conversation?->status === 'done' && ! ($this->canRate($conversation) && preg_match('/^[1-5]$/', $body))) {
            return redirect()->route('support.show', $conversation->id)->withErrors(__('This chat is closed. Continue it or start a new one first.'));
        }
        $message = $inbox->receiveWeb(current_user(), $body, $conversation, isset($data['reply_to']) ? (int) $data['reply_to'] : null);

        return redirect()->route('support.show', $message->conversation_id);
    }

    public function reopen(CsInbox $inbox, int $chat): RedirectResponse
    {
        $conversation = $this->find($chat);
        if ($conversation->status === 'done') {
            $conversation->fill(['status' => 'open', 'resolved_at' => null, 'rating_asked_at' => null])->save();
            $inbox->log($conversation, current_user(), 'reopened');
        }

        return redirect()->route('support.show', $conversation->id);
    }

    /** The star poll. Works while the question is open, also if staff reopened the chat since. */
    public function rate(Request $request, CsInbox $inbox, int $chat): RedirectResponse
    {
        $data = $request->validate(['rating' => ['required', 'integer', 'between:1,5'], 'note' => ['nullable', 'string', 'max:500']]);
        $stars = (int) $data['rating'];
        $conversation = $this->find($chat);
        if ($this->canRate($conversation)) {
            $conversation->forceFill(['rating' => $stars, 'rating_note' => trim($data['note'] ?? '') ?: null, 'rating_asked_at' => null])->save();
            $inbox->log($conversation, null, 'rated', (string) $stars);
        }

        return redirect()->route('support.show', $conversation->id)->with('status', __('Thank you for your rating.'));
    }

    private function seen(Conversation $conversation): void
    {
        if (! session()->has('impersonate')) {
            CsReply::seen(current_user(), $conversation->id);
        }
    }

    private function mine()
    {
        return Conversation::where('channel', 'web')->where('user_id', current_user()->id);
    }

    private function find(int $id): Conversation
    {
        return $this->mine()->findOrFail($id);
    }

    private function canRate(Conversation $conversation): bool
    {
        return (bool) $conversation->rating_asked_at?->gt(now()->subDays(2));
    }

    /** Staff's internal notes ('int') never leave the CRM. */
    private function messages(Conversation $conversation)
    {
        return $conversation->messages()->whereIn('direction', ['in', 'out'])->latest('id')->limit(100)->get()->reverse()->values();
    }

    private function page(?Conversation $chat): View
    {
        return view('customer.support', [
            'chat' => $chat,
            'messages' => $chat ? $this->messages($chat) : collect(),
            'closed' => $chat?->status === 'done',
            'canRate' => $chat && $this->canRate($chat),
            'attach' => $this->attachments(),
        ]);
    }

    /** The artist's own releases and publishing, as ready-to-send text. */
    private function attachments(): array
    {
        $profile = current_user()->profile;
        $status = fn (?string $s) => config("release-status.$s.0") ?? Str::headline((string) $s);
        $text = fn (string $head, array $lines) => implode("\n", [$head, ...array_map(
            fn ($k, $v) => "$k: $v", array_keys(array_filter($lines)), array_filter($lines))]);

        // Releases use a fixed layout the team asked for: every line stays, "-" when unknown.
        $release = fn ($r) => implode("\n", array_map(fn ($label, $value) => "$label : ".($value ?: '-'), [
            'Judul Rilisan', 'Nama Artis', 'UPC', 'ISRC', 'Tanggal Release',
        ], [
            $r->title,
            collect($r->primaryartists)->map(fn ($a) => is_string($a) ? $a : ($a->name ?? null))->filter()->implode(', '),
            $r->upc,
            $r->tracks->pluck('isrc')->filter()->implode(', '),
            ($date = $r->finalreleaseddate ?: $r->releaseon ?: $r->releaseddate) ? Carbon::parse($date)->translatedFormat('j F Y') : null,
        ]));

        return [
                __('My releases') => $profile?->releases()->with('tracks')->latest('id')->get()->map(fn ($r) => [
                    'title' => $r->title,
                    'text' => $release($r),
                ]),
                __('My publishing') => $profile?->publishings()->latest('id')->get()->map(fn ($p) => [
                    'title' => $p->title,
                    'text' => $text('['.__('Publishing').' #'.$p->id.']', [__('Title') => $p->title, 'ISRC' => $p->isrc, 'ISWC' => $p->iswc, 'Status' => $status($p->status)]),
                ]),
            ];
    }
}
