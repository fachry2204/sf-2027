<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Support\Str;
use RuntimeException;
use App\Services\LandingSettings;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\Controller;
use App\Models\Cs\Article;
use App\Models\Cs\Conversation;
use App\Models\Cs\Template;
use App\Models\Cs\Ticket;
use App\Models\User\User;
use App\Services\CsSettings;
use App\Services\GeminiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** CRM pages around the chat inbox: dashboard, contacts, tickets, knowledge base and settings. */
class CrmController extends Controller
{
    /** shortcut: a fixed one hour, clock time; make it a setting with business hours in stage 2. */
    private const OVERDUE_HOURS = 1;

    public function dashboard(): View
    {
        $open = Conversation::where('status', '!=', 'done');
        $answered = Conversation::whereNotNull('first_response_at')->where('first_response_at', '>=', now()->subDays(7))->get(['created_at', 'first_response_at']);
        $openBy = (clone $open)->selectRaw('assigned_to, count(*) as n')->groupBy('assigned_to')->pluck('n', 'assigned_to');
        $doneBy = Conversation::where('resolved_at', '>=', today())->selectRaw('assigned_to, count(*) as n')->groupBy('assigned_to')->pluck('n', 'assigned_to');
        $staff = User::whereKey($openBy->keys()->merge($doneBy->keys())->filter()->unique())->pluck('name', 'id');

        return view('crm.dashboard', [
            'waiting' => (clone $open)->where('awaiting_reply', true)->count(),
            'overdue' => (clone $open)->where('awaiting_reply', true)->where('waiting_since', '<', now()->subHours(self::OVERDUE_HOURS))->count(),
            'doneToday' => $doneBy->sum(),
            'lateTickets' => Ticket::overdue()->count(),
            'rating' => Conversation::where('rating', '>', 0)->where('last_message_at', '>=', now()->subDays(30))->avg('rating'),
            'firstReply' => $answered->isEmpty() ? null : (int) round($answered->avg(fn ($c) => $c->created_at->diffInMinutes($c->first_response_at, true))),
            'categories' => Conversation::where('last_message_at', '>=', now()->subDays(7))->whereNotNull('category')
                ->selectRaw('category, count(*) as n')->groupBy('category')->orderByDesc('n')->pluck('n', 'category'),
            // '' is the "nobody" group: a null assigned_to plucks to an empty key.
            'load' => $openBy->keys()->merge($doneBy->keys())->unique()->map(fn ($id) => [
                'name' => $staff[$id] ?? __('Nobody'), 'open' => $openBy[$id] ?? 0, 'done' => $doneBy[$id] ?? 0,
            ])->sortByDesc('open'),
        ]);
    }

    public function contacts(Request $request): View
    {
        $search = mb_substr(trim((string) $request->query('q', '')), 0, 100);
        $like = '%'.addcslashes($search, '%_\\').'%';
        $segment = in_array($request->query('segment'), ['new', 'active', 'inactive', 'label'], true) ? $request->query('segment') : '';
        $tag = mb_substr((string) $request->query('tag', ''), 0, 30);
        $recent = fn ($p) => $p->whereHas('releases', fn ($r) => $r->where('created_at', '>=', now()->subMonths(6)));
        $contacts = User::whereHas('profile')
            ->when($segment === 'new', fn ($q) => $q->where('created_at', '>=', now()->subDays(30)))
            ->when($segment === 'active', fn ($q) => $q->whereHas('profile', $recent))
            ->when($segment === 'inactive', fn ($q) => $q->whereDoesntHave('profile', $recent))
            ->when($segment === 'label', fn ($q) => $q->whereHas('profile', fn ($p) => $p->where('is_company', true)))
            ->when($tag !== '', fn ($q) => $q->whereIn('id', DB::table('cs_tags')->where('name', $tag)->select('user_id')))
            ->with(['profile' => fn ($q) => $q->withCount('releases')])
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like)
                ->orWhereHas('profile', fn ($p) => $p->where('phone', 'like', $like)->orWhere('firstname', 'like', $like)->orWhere('lastname', 'like', $like))))
            ->orderBy('name')->paginate(20)->withQueryString();

        return view('crm.contacts', [
            'contacts' => $contacts,
            'q' => $search,
            'segment' => $segment,
            'tag' => $tag,
            'allTags' => DB::table('cs_tags')->distinct()->orderBy('name')->pluck('name'),
            'lastChat' => Conversation::whereIn('user_id', $contacts->pluck('id'))->selectRaw('user_id, max(last_message_at) as at')->groupBy('user_id')->pluck('at', 'user_id'),
        ]);
    }

    public function contact(User $user): View
    {
        abort_unless($user->profile, 404);

        return view('crm.contact', [
            'contact' => $user,
            'profile' => $user->profile,
            'chats' => Conversation::where('user_id', $user->id)->orderByDesc('last_message_at')->get(),
            'tags' => DB::table('cs_tags')->where('user_id', $user->id)->orderBy('name')->get(),
            'tickets' => Ticket::where('user_id', $user->id)->latest('id')->limit(10)->get(),
        ]);
    }

    public function addTag(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->profile, 404);
        $data = $request->validate(['name' => ['required', 'string', 'max:30']]);
        DB::table('cs_tags')->insertOrIgnore(['user_id' => $user->id, 'name' => mb_strtolower(trim($data['name']))]);

        return redirect()->route('crm.contacts.show', $user);
    }

    public function removeTag(User $user, int $tag): RedirectResponse
    {
        DB::table('cs_tags')->where('user_id', $user->id)->where('id', $tag)->delete();

        return redirect()->route('crm.contacts.show', $user);
    }

    public function tickets(Request $request): View
    {
        $filter = in_array($request->query('f'), ['overdue', 'mine', 'done'], true) ? $request->query('f') : 'open';

        return view('crm.tickets', [
            'filter' => $filter,
            'tickets' => Ticket::with(['user', 'assignee'])
                ->when($filter === 'done', fn ($q) => $q->where('status', 'done'), fn ($q) => $q->where('status', '!=', 'done'))
                ->when($filter === 'overdue', fn ($q) => $q->overdue())
                ->when($filter === 'mine', fn ($q) => $q->where('assigned_to', current_user()->id))
                ->orderBy('due_on')->orderBy('id')->paginate(20)->withQueryString(),
        ]);
    }

    public function createTicket(Request $request): View
    {
        $chat = Conversation::find((int) $request->query('c'));

        return $this->ticketForm(new Ticket([
            'conversation_id' => $chat?->id,
            'user_id' => $chat?->user_id ?? User::find((int) $request->query('u'))?->id,
            'category' => $chat?->category,
            'priority' => $chat?->priority ?? 'normal',
            'status' => 'open',
            'assigned_to' => current_user()->id,
            'due_on' => now('Asia/Jakarta')->addWeekdays(3),
        ]));
    }

    public function editTicket(Ticket $ticket): View
    {
        return $this->ticketForm($ticket);
    }

    public function saveTicket(Request $request, ?Ticket $ticket = null): RedirectResponse
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:4000'],
            'category' => ['nullable', Rule::in(array_keys(Conversation::CATEGORIES))],
            'priority' => ['required', Rule::in(['normal', 'high'])],
            'status' => ['required', Rule::in(array_keys(Ticket::STATUSES))],
            'assigned_to' => ['nullable', 'integer', Rule::exists('users', 'id')],
            'due_on' => ['nullable', 'date'],
            'conversation_id' => ['nullable', 'integer', Rule::exists('cs_conversations', 'id')],
            'user_id' => ['nullable', 'integer', Rule::exists('users', 'id')],
        ]);
        // Who the ticket is about is fixed when it is opened.
        if ($ticket) {
            unset($data['conversation_id'], $data['user_id']);
        }
        $ticket ??= new Ticket;
        $ticket->fill($data);
        $ticket->resolved_at = $ticket->status === 'done' ? ($ticket->resolved_at ?? now()) : null;
        $ticket->save();

        return redirect()->route('crm.tickets.index')->with('status', __('Ticket saved.'));
    }

    private function ticketForm(Ticket $ticket): View
    {
        return view('crm.ticket', ['ticket' => $ticket, 'agents' => User::whereHas('roles')->orderBy('name')->pluck('name', 'id')]);
    }

    public function articles(Request $request): View
    {
        $search = mb_substr(trim((string) $request->query('q', '')), 0, 100);
        $like = '%'.addcslashes($search, '%_\\').'%';

        return view('crm.articles', [
            'q' => $search,
            'articles' => Article::when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('body', 'like', $like)))->orderBy('title')->get(),
        ]);
    }

    public function saveArticle(Request $request, ?Article $article = null): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'category' => ['nullable', Rule::in(array_keys(Conversation::CATEGORIES))],
            'body' => ['required', 'string', 'max:4000'],
        ]);
        ($article ?? new Article)->fill($data + ['ai_allowed' => $request->boolean('ai_allowed')])->save();

        return redirect()->route('crm.articles.index')->with('status', __('Article saved.'));
    }

    /** The switch on an article card saves by itself. */
    public function toggleArticleAi(Request $request, Article $article): Response
    {
        $article->update($request->validate(['ai_allowed' => ['required', 'boolean']]));

        return response()->noContent();
    }

    /** Drafts articles about SoundFresh from its public page and what is already known; staff switch them on. */
    public function generateArticles(Request $request, GeminiService $gemini, LandingSettings $landing): RedirectResponse
    {
        $allowed = $request->boolean('ai_allowed');
        $page = app(LandingController::class)->preview($landing)->render();
        $facts = Str::squish(strip_tags(preg_replace('#<(script|style|svg)\b.*?</\1>#is', ' ', $page)));
        $facts = mb_substr($facts."\n".CsSettings::all()['ai_knowledge'], 0, 30000);
        $this->later(function () use ($gemini, $facts, $allowed) {
            $text = $gemini->chat('Susun basis pengetahuan layanan pelanggan SoundFresh dalam bahasa Indonesia, hanya dari SUMBER. '
                .'Jangan menambah fakta, angka, harga, atau janji yang tidak tertulis. Tulis 4 sampai 10 topik tanya jawab. '
                .'Setiap topik diawali baris "## Judul topik" lalu jawabannya.', [['role' => 'user', 'parts' => [['text' => "SUMBER:\n".$facts]]]]);
            $made = 0;
            foreach (preg_split('/^##\s+/m', "\n".$text) as $block) {
                [$title, $body] = array_pad(explode("\n", trim($block), 2), 2, '');
                $title = Str::limit(trim($title, " *#\r"), 140);
                if ($title !== '' && trim($body) !== '' && ! Article::where('title', $title)->exists()) {
                    Article::create(['title' => $title, 'body' => mb_substr(trim($body), 0, 4000), 'ai_allowed' => $allowed]);
                    $made++;
                }
            }

            return $allowed
                ? __(':n articles added. The AI may already use them, so check them soon.', ['n' => $made])
                : __(':n articles drafted. Check them, then switch on "AI may use this".', ['n' => $made]);
        });

        return redirect()->route('crm.articles.index')->with('status', __('Gemini is working on it. Reload this page in a minute or two.'));
    }

    /** A PDF or Word file becomes articles the AI may use. */
    public function uploadArticle(Request $request, GeminiService $gemini): RedirectResponse
    {
        $file = $request->validate(['file' => ['required', 'file', 'max:5120', 'mimes:pdf,docx']])['file'];
        $pdf = strtolower($file->getClientOriginalExtension()) === 'pdf';
        $name = Str::limit(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME), 130, '');
        if (! $pdf) {
            try {
                $count = $this->addArticles($name, $this->docxText($file->getRealPath()));
            } catch (RuntimeException $e) {
                return back()->withErrors($e->getMessage());
            }

            return redirect()->route('crm.articles.index')->with('status', __('File added as :n article(s).', ['n' => $count]));
        }
        // Read now: the upload is gone once the response is sent.
        $bytes = file_get_contents($file->getRealPath());
        $this->later(fn () => __('File added as :n article(s).', ['n' => $this->addArticles($name, $this->pdfText($gemini, $bytes))]));

        return redirect()->route('crm.articles.index')->with('status', __('Gemini is working on it. Reload this page in a minute or two.'));
    }

    /** Slow Gemini work runs after the page has loaded; its outcome is shown on the next visit. */
    private function later(\Closure $work): void
    {
        $key = 'crm.knowledge.'.current_user()->id;
        dispatch(function () use ($work, $key) {
            try {
                Cache::put($key, $work(), 3600);
            } catch (RuntimeException $e) {
                Cache::put($key, $e->getMessage(), 3600);
            }
        })->afterResponse();
    }

    private function addArticles(string $name, string $text): int
    {
        $text = trim($text);
        if ($text === '') {
            throw new RuntimeException(__('No text could be read from that file.'));
        }
        $parts = mb_str_split(mb_substr($text, 0, 40000), 4000);
        foreach ($parts as $i => $part) {
            Article::create(['title' => $name.(count($parts) > 1 ? ' ('.($i + 1).'/'.count($parts).')' : ''), 'body' => $part, 'ai_allowed' => true]);
        }

        return count($parts);
    }

    private function pdfText(GeminiService $gemini, string $bytes): string
    {
        return $gemini->chat('Salin seluruh teks dokumen ini apa adanya, tanpa komentar.', [['role' => 'user', 'parts' => [
            ['inline_data' => ['mime_type' => 'application/pdf', 'data' => base64_encode($bytes)]],
        ]]]);
    }

    private function docxText(string $path): string
    {
        $zip = new \ZipArchive;
        $xml = $zip->open($path) === true ? $zip->getFromName('word/document.xml') : false;
        if ($xml === false || strlen($xml) > 20 * 1024 * 1024) {
            throw new RuntimeException(__('That Word file could not be opened.'));
        }

        return html_entity_decode(strip_tags(str_replace(['</w:p>', '<w:tab/>', '<w:br/>'], ["\n", ' ', "\n"], $xml)), ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    public function deleteArticle(Article $article): RedirectResponse
    {
        $article->delete();

        return redirect()->route('crm.articles.index')->with('status', __('Article deleted.'));
    }

    public function templates(): View
    {
        return view('crm.templates', [
            'templates' => Template::orderBy('label')->get(),
            'settings' => CsSettings::all(),
            'aiArticles' => Article::where('ai_allowed', true)->orderBy('title')->pluck('title'),
            'hasKey' => (bool) app(GeminiService::class)->key(),
        ]);
    }

    public function saveAi(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ai_mode' => ['required', Rule::in(['off', 'draft', 'auto'])],
            'ai_instructions' => ['required', 'string', 'max:2000'],
            'ai_knowledge' => ['nullable', 'string', 'max:20000'],
        ]);
        CsSettings::save(['ai_knowledge' => (string) ($data['ai_knowledge'] ?? '')] + $data);

        return redirect()->route('crm.templates.index')->with('status', __('Settings saved.'));
    }

    public function saveSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'days' => ['required_if:hours_on,1', 'array'],
            'days.*' => ['integer', 'between:1,7'],
            'open' => ['required', 'date_format:H:i'],
            'close' => ['required', 'date_format:H:i', 'after:open'],
            'away' => ['required', 'string', 'max:1000'],
            'rating' => ['required', 'string', 'max:1000'],
        ]);
        CsSettings::save(['hours_on' => $request->boolean('hours_on'), 'rating_on' => $request->boolean('rating_on'), 'days' => array_map('intval', $data['days'] ?? [])] + $data);

        return redirect()->route('crm.templates.index')->with('status', __('Settings saved.'));
    }

    public function saveTemplate(Request $request, ?Template $template = null): RedirectResponse
    {
        $data = $request->validate(['label' => ['required', 'string', 'max:80'], 'body' => ['required', 'string', 'max:4000']]);
        ($template ?? new Template)->fill($data)->save();

        return redirect()->route('crm.templates.index')->with('status', __('Quick reply saved.'));
    }

    public function deleteTemplate(Template $template): RedirectResponse
    {
        $template->delete();

        return redirect()->route('crm.templates.index')->with('status', __('Quick reply deleted.'));
    }
}
