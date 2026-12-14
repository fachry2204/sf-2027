<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Cs\Conversation;
use App\Models\Cs\Template;
use App\Models\User\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** CRM pages around the chat inbox: dashboard, contacts and quick replies. */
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
        $contacts = User::whereHas('profile')
            ->with(['profile' => fn ($q) => $q->withCount('releases')])
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like)
                ->orWhereHas('profile', fn ($p) => $p->where('phone', 'like', $like)->orWhere('firstname', 'like', $like)->orWhere('lastname', 'like', $like))))
            ->orderBy('name')->paginate(20)->withQueryString();

        return view('crm.contacts', [
            'contacts' => $contacts,
            'q' => $search,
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
        ]);
    }

    public function templates(): View
    {
        return view('crm.templates', ['templates' => Template::orderBy('label')->get()]);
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
