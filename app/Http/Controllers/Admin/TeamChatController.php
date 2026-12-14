<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Cs\Message;
use App\Models\Cs\StaffMessage;
use App\Models\User\User;
use App\Notifications\CsReply;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Private messages between staff, including chat messages passed on from the inbox. */
class TeamChatController extends Controller
{
    public function index(Request $request): View
    {
        $me = current_user()->id;
        $current = $request->query('u') ? $this->colleague((int) $request->query('u')) : null;

        return view('crm.team', [
            'current' => $current,
            'messages' => $current ? $this->thread($current) : collect(),
            'staff' => User::whereHas('roles')->whereKeyNot($me)->orderBy('name')->get(['id', 'name']),
            'unread' => StaffMessage::where('to_id', $me)->whereNull('read_at')->selectRaw('from_id, count(*) as n')->groupBy('from_id')->pluck('n', 'from_id'),
        ]);
    }

    public function poll(int $user): JsonResponse
    {
        return response()->json(['html' => view('crm._team_messages', ['messages' => $this->thread($this->colleague($user))])->render()]);
    }

    public function store(Request $request, int $user): RedirectResponse
    {
        $to = $this->colleague($user);
        $data = $request->validate(['body' => ['required', 'string', 'max:4000'], 'reply_to' => ['nullable', 'integer']]);
        $quoted = empty($data['reply_to']) ? null : StaffMessage::between(current_user()->id, $to->id)->whereKey($data['reply_to'])->value('id');
        $this->post($to, trim($data['body']), ['reply_to_id' => $quoted]);

        return redirect()->route('crm.team', ['u' => $to->id]);
    }

    /** Passes one chat message (and an optional remark) to a colleague. */
    public function forward(Request $request, Message $message): RedirectResponse
    {
        $data = $request->validate(['to' => ['required', 'integer'], 'note' => ['nullable', 'string', 'max:1000']]);
        $to = $this->colleague((int) $data['to']);
        $chat = $message->conversation;
        $text = 'Diteruskan dari chat '.$chat->displayName().":\n\"".($message->body ?? '[Gambar]').'"';
        $this->post($to, trim($text."\n".($data['note'] ?? '')), ['conversation_id' => $chat->id]);

        return redirect()->route('crm.team', ['u' => $to->id]);
    }

    private function post(User $to, string $body, array $extra): void
    {
        $me = current_user();
        StaffMessage::create(['from_id' => $me->id, 'to_id' => $to->id, 'body' => $body] + $extra);
        CsReply::ring($to, 'team:'.$me->id, 'Chat tim: '.$me->name, Str::squish($body), ['name' => 'crm.team', 'id' => ['u' => $me->id]]);
    }

    private function colleague(int $id): User
    {
        return User::whereHas('roles')->whereKeyNot(current_user()->id)->findOrFail($id);
    }

    /** Opening a thread reads it. */
    private function thread(User $with)
    {
        $me = current_user();
        if (! session()->has('impersonate')) {
            StaffMessage::where(['from_id' => $with->id, 'to_id' => $me->id])->whereNull('read_at')->update(['read_at' => now()]);
            CsReply::seen($me, 'team:'.$with->id);
        }

        return StaffMessage::between($me->id, $with->id)->with(['quoted.sender', 'chat'])->latest('id')->limit(200)->get()->reverse()->values();
    }
}
