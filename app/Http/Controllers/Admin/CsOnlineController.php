<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Cs\Article;
use App\Models\Cs\Conversation;
use App\Models\Cs\Message;
use App\Notifications\CsReply;
use App\Services\CsSettings;
use App\Models\Cs\Template;
use App\Models\User\User;
use App\Services\CsMemory;
use App\Services\CsInbox;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** CRM > WhatsApp inbox, fed by the MPWA webhook. */
class CsOnlineController extends Controller
{
    private const PER_PAGE = 10;

    public function __construct(private CsInbox $inbox) {}

    public function index(Request $request): View|RedirectResponse
    {
        $current = $this->current($request);
        // A link to a chat of the other channel lands on that channel's page.
        if ($current && $current->channel !== $this->channel($request)) {
            return redirect()->route($current->channel === 'web' ? 'admin.cs.web' : 'admin.cs.index', $request->query());
        }
        $channel = $this->channel($request);
        if ($current) {
            CsReply::seen(current_user(), $current->id);
        }

        return view('admin.cs-online.index', [
            'channel' => $channel,
            'aiOn' => CsSettings::all()['ai_mode'] !== 'off',
            'aiActive' => (bool) $current?->aiActive(CsSettings::all()),
            'inboxRoute' => $channel === 'web' ? 'admin.cs.web' : 'admin.cs.index',
            'articles' => Article::orderBy('title')->pluck('body', 'title'),
            'stats' => $this->stats($channel),
            'list' => $this->list($request),
            'current' => $current,
            'messages' => $current ? $current->messages()->with('sender')->latest('id')->limit(200)->get()->reverse()->values() : collect(),
            'activities' => $current ? $current->activities()->with('user')->latest('id')->limit(5)->get() : collect(),
            'pastAnswers' => $current ? CsMemory::pairs() : collect(),
            'agents' => User::whereHas('roles')->orderBy('name')->get(['id', 'name']),
            'templates' => Template::orderBy('label')->pluck('body', 'label'),
            'filters' => $this->filters($request),
        ]);
    }

    /** Called every few seconds by the page: fresh list and counters, plus messages newer than `after`. */
    public function poll(Request $request): JsonResponse
    {
        $current = $this->current($request);
        $after = (int) $request->query('after', 0);
        $new = $current ? $current->messages()->with('sender')->where('id', '>', $after)->orderBy('id')->limit(100)->get() : collect();
        $prevDate = $after ? Message::whereKey($after)->value('created_at') : null;

        return response()->json([
            'stats' => $this->stats($this->channel($request)),
            'list' => view('admin.cs-online._list', ['list' => $this->list($request), 'current' => $current, 'filters' => $this->filters($request), 'inboxRoute' => $this->channel($request) === 'web' ? 'admin.cs.web' : 'admin.cs.index'])->render(),
            'messages' => $new->isEmpty() ? '' : view('admin.cs-online._messages', ['messages' => $new, 'prevDate' => $prevDate])->render(),
            'last_id' => $new->last()?->id ?? $after,
        ]);
    }

    public function send(Request $request, Conversation $conversation): JsonResponse|RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:4000'], 'reply_to' => ['nullable', 'integer']]);
        $message = $this->inbox->send($conversation, trim($data['body']), current_user(), isset($data['reply_to']) ? (int) $data['reply_to'] : null);

        return $this->messageResponse($request, $conversation, $message);
    }

    /** Hands the chat to the AI, or takes it back. */
    public function assignAi(Request $request, Conversation $conversation): RedirectResponse
    {
        abort_if(CsSettings::all()['ai_mode'] === 'off', 404);
        if ($request->input('do') === 'take') {
            $this->inbox->takeOver($conversation, current_user());

            return back()->with('status', __('The chat is yours. The AI stops answering.'));
        }
        $error = $this->inbox->assignAi($conversation, current_user());

        return $error === null ? back()->with('status', __('The AI now answers this chat. Its reply appears in a moment.')) : back()->with('error', $error);
    }

    public function note(Request $request, Conversation $conversation): JsonResponse|RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:4000']]);

        return $this->messageResponse($request, $conversation, $this->inbox->note($conversation, trim($data['body']), current_user()));
    }

    public function retry(Request $request, Conversation $conversation, Message $message): JsonResponse|RedirectResponse
    {
        abort_unless($message->conversation_id === $conversation->id && $message->direction === 'out' && $message->status === 'failed', 404);
        $this->inbox->deliver($message);

        return $this->messageResponse($request, $conversation, $message);
    }

    /** For good: the messages, their pictures and history go too. Tickets and team chat copies stay. */
    public function destroy(Conversation $conversation): RedirectResponse
    {
        $messages = DB::table('cs_messages')->where('conversation_id', $conversation->id);
        $files = (clone $messages)->whereNotNull('media_path')->pluck('media_path')->all();

        DB::transaction(function () use ($conversation, $messages) {
            $messages->delete();
            DB::table('cs_activities')->where('conversation_id', $conversation->id)->delete();
            DB::table('cs_tickets')->where('conversation_id', $conversation->id)->update(['conversation_id' => null]);
            DB::table('cs_staff_messages')->where('conversation_id', $conversation->id)->update(['conversation_id' => null]);
            DB::table('notifications')->where('type', CsReply::class)->where('data->thread', $conversation->id)->delete();
            $conversation->delete();
        });
        Storage::disk('local')->delete($files);

        return redirect()->route($conversation->channel === 'web' ? 'admin.cs.web' : 'admin.cs.index')->with('status', __('Chat deleted.'));
    }

    public function update(Request $request, Conversation $conversation): RedirectResponse
    {
        $data = $request->validate([
            'assigned_to' => ['nullable', 'integer', Rule::exists('users', 'id')],
            'priority' => ['nullable', Rule::in(['normal', 'high'])],
            'status' => ['nullable', Rule::in(array_keys(Conversation::STATUSES))],
            'category' => ['nullable', Rule::in(array_keys(Conversation::CATEGORIES))],
        ]);
        $user = current_user();

        if ($request->has('assigned_to') && (int) $data['assigned_to'] !== (int) $conversation->assigned_to) {
            $conversation->assigned_to = $data['assigned_to'] ?: null;
            $this->inbox->log($conversation, $user, 'assigned', $conversation->assigned_to ? User::find($conversation->assigned_to)?->name : null);
        }
        if (! empty($data['priority']) && $data['priority'] !== $conversation->priority) {
            $conversation->priority = $data['priority'];
            $this->inbox->log($conversation, $user, 'priority', $data['priority']);
        }
        $resolved = false;
        if (! empty($data['status']) && $data['status'] !== $conversation->status) {
            $resolved = $data['status'] === 'done';
            $conversation->status = $data['status'];
            $conversation->resolved_at = $data['status'] === 'done' ? now() : null;
            if ($data['status'] === 'done') {
                $conversation->fill(['awaiting_reply' => false, 'unread_count' => 0, 'waiting_since' => null]);
            }
            $this->inbox->log($conversation, $user, 'status', $data['status']);
        }
        if ($request->has('category') && ($data['category'] ?? null) !== $conversation->category) {
            $conversation->category = $data['category'] ?? null;
            $this->inbox->log($conversation, $user, 'category', $conversation->category);
        }
        $handedTo = $conversation->isDirty('assigned_to') && $conversation->assigned_to !== current_user()->id ? $conversation->assigned_to : null;
        if ($handedTo) { // a colleague has it now: the AI stays quiet
            $conversation->ai_assigned = false;
            $conversation->staff_held_at = now();
        }
        if ($conversation->status === 'done') {
            $conversation->ai_assigned = false;
            $conversation->staff_held_at = null;
        }
        $conversation->save();
        if ($handedTo && ($staff = User::whereHas('roles')->find($handedTo))) {
            CsReply::ring($staff, $conversation->id, 'Chat diteruskan ke Anda: '.$conversation->displayName(), 'Dari '.current_user()->name, ['name' => $conversation->channel === 'web' ? 'admin.cs.web' : 'admin.cs.index', 'id' => ['c' => $conversation->id]]);
        }
        if ($resolved) {
            $this->inbox->askRating($conversation);
        }

        $back = redirect()->route('admin.cs.index', ['c' => $conversation->id] + $request->only('q', 'tab'));

        if (! $handedTo) {
            return $back;
        }

        // Straight to the channel's own page: a second redirect would lose the notice.
        return redirect()->route($conversation->channel === 'web' ? 'admin.cs.web' : 'admin.cs.index', ['c' => $conversation->id] + $request->only('q', 'tab'))
            ->with('status', __('Chat transferred to :name.', ['name' => User::find($handedTo)?->name]));
    }

    public function media(Message $message): StreamedResponse
    {
        abort_unless($message->media_path && Storage::disk('local')->exists($message->media_path), 404);

        return Storage::disk('local')->response($message->media_path, null, ['Cache-Control' => 'private, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function messageResponse(Request $request, Conversation $conversation, Message $message): JsonResponse|RedirectResponse
    {
        if ($request->wantsJson()) {
            return response()->json([
                'id' => $message->id,
                'status' => $message->status,
                'html' => view('admin.cs-online._messages', ['messages' => collect([$message->load('sender')]), 'prevDate' => $conversation->messages()->where('id', '<', $message->id)->max('created_at')])->render(),
            ]);
        }

        return redirect()->route('admin.cs.index', ['c' => $conversation->id])
            ->with($message->status === 'failed' ? 'error' : 'status', match ($message->status) {
                'failed' => __('Message not sent: :msg', ['msg' => $message->error]),
                'note' => __('Note saved.'),
                default => __('Message sent.'),
            });
    }

    /** The open conversation; opening it marks its messages as read. */
    private function current(Request $request): ?Conversation
    {
        $id = (int) $request->query('c');
        $conversation = $id ? Conversation::with(['user.profile', 'assignee'])->find($id) : null;
        if ($conversation && $conversation->unread_count > 0) {
            $conversation->forceFill(['unread_count' => 0])->save();
        }

        return $conversation;
    }

    private function filters(Request $request): array
    {
        $tab = $request->query('tab');

        return [
            'q' => mb_substr(trim((string) $request->query('q', '')), 0, 100),
            'tab' => in_array($tab, ['unread', 'assigned', 'done'], true) ? $tab : 'all',
        ];
    }

    private function channel(Request $request): string
    {
        return $request->route('channel') === 'web' || $request->query('channel') === 'web' ? 'web' : 'wa';
    }

    private function list(Request $request): LengthAwarePaginator
    {
        $f = $this->filters($request);

        return Conversation::query()
            ->where('channel', $this->channel($request))
            ->with('user.profile')
            ->when($f['q'] !== '', function ($q) use ($f) {
                $like = '%'.addcslashes($f['q'], '%_\\').'%';
                $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('phone', 'like', $like)->orWhere('last_preview', 'like', $like));
            })
            // Resolved chats leave the queue; a search still finds them.
            ->when($f['tab'] === 'done', fn ($q) => $q->where('status', 'done'))
            ->when($f['tab'] !== 'done' && $f['q'] === '', fn ($q) => $q->where('status', '!=', 'done'))
            ->when($f['tab'] === 'unread', fn ($q) => $q->where('unread_count', '>', 0))
            ->when($f['tab'] === 'assigned', fn ($q) => $q->where('assigned_to', current_user()->id))
            ->orderByDesc('last_message_at')->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withPath(route($this->channel($request) === 'web' ? 'admin.cs.web' : 'admin.cs.index'))
            ->appends(array_filter(['q' => $f['q'], 'tab' => $f['tab'] === 'all' ? null : $f['tab']]));
    }

    private function stats(string $channel): array
    {
        $all = fn () => Conversation::where('channel', $channel);

        return [
            'unread' => $all()->where('unread_count', '>', 0)->count(),
            'waiting' => $all()->where('awaiting_reply', true)->count(),
            'high' => $all()->where('priority', 'high')->where('status', '!=', 'done')->count(),
            'all' => $all()->where('status', '!=', 'done')->count(),
            'done' => $all()->where('status', 'done')->count(),
            'mine' => $all()->where('assigned_to', current_user()->id)->where('status', '!=', 'done')->count(),
        ];
    }
}
