<?php

namespace App\Services;

use App\Models\Cs\Activity;
use App\Models\Cs\Conversation;
use App\Models\Cs\Message;
use App\Models\Cs\Ticket;
use App\Models\User\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Every number on the CRM dashboard, read from the chats and tickets. Nothing is estimated. */
class CrmDashboard
{
    public const RANGES = [7, 30, 90];

    /** shortcut: a fixed one hour, clock time; make it a setting with business hours. */
    private const SLA_MINUTES = 60;

    public function data(int $days): array
    {
        $days = in_array($days, self::RANGES, true) ? $days : self::RANGES[0];
        $from = today()->subDays($days - 1);
        $open = Conversation::where('status', '!=', 'done');
        $waiting = (clone $open)->where('awaiting_reply', true);

        $replied = Conversation::whereNotNull('first_response_at')->where('first_response_at', '>=', $from->copy()->subDays($days))->get(['assigned_to', 'created_at', 'first_response_at']);
        $reply = $this->average($replied->where('first_response_at', '>=', $from));
        $doneToday = Conversation::where('resolved_at', '>=', today())->count();
        $rating = fn ($since, $until) => Conversation::where('rating', '>', 0)->where('last_message_at', '>=', $since)->where('last_message_at', '<', $until)->avg('rating');
        $stars = $rating(now()->subDays(30), now()->addMinute());
        $recent = Conversation::where('last_message_at', '>=', $from);

        return [
            'days' => $days,
            'waiting' => (clone $waiting)->count(),
            'overdue' => (clone $waiting)->where('waiting_since', '<', now()->subMinutes(self::SLA_MINUTES))->count(),
            'reply' => $reply,
            'replyChange' => $this->change($reply, $this->average($replied->where('first_response_at', '<', $from))),
            'doneToday' => $doneToday,
            'doneChange' => $this->change($doneToday, Conversation::where('resolved_at', '>=', today()->subDay())->where('resolved_at', '<', today())->count()),
            'lateTickets' => Ticket::overdue()->count(),
            'rating' => $stars,
            'ratingChange' => $this->change($stars, $rating(now()->subDays(60), now()->subDays(30))),
            'trend' => $this->trend($days),
            'tickets' => $this->ticketStatus(),
            'sources' => (clone $recent)->selectRaw('channel, count(*) as n')->groupBy('channel')->pluck('n', 'channel'),
            'categories' => (clone $recent)->whereNotNull('category')->selectRaw('category, count(*) as n')->groupBy('category')->orderByDesc('n')->pluck('n', 'category'),
            'replies' => $this->replies($from),
            'team' => $this->team($from, $replied->where('first_response_at', '>=', $from)),
            'latestTickets' => $this->latestTickets(),
            'active' => (clone $open)->with('user.profile')->orderByDesc('last_message_at')->limit(4)->get(),
            'activity' => $this->activity(),
        ];
    }

    /** Messages sent out; no sender means the robot (AI and automatic messages). */
    private function replies(Carbon $from): array
    {
        $out = Message::where('direction', 'out')->where('created_at', '>=', $from);

        return [
            'ai' => (clone $out)->whereNull('sent_by')->count(),
            'staff' => (clone $out)->whereNotNull('sent_by')->count(),
            'handoff' => Activity::where('action', 'ai_handoff')->where('created_at', '>=', $from)->count(),
        ];
    }

    private function minutes(Conversation $c): float
    {
        return $c->created_at->diffInMinutes($c->first_response_at, true);
    }

    private function average(Collection $rows): ?int
    {
        return $rows->isEmpty() ? null : (int) round($rows->avg(fn ($c) => $this->minutes($c)));
    }

    /** Percent against the period before; null when there is nothing to compare with. */
    private function change(float|int|string|null $now, float|int|string|null $before): ?int
    {
        return $now === null || ! (float) $before ? null : (int) round(($now - $before) / $before * 100);
    }

    /** Per day: new chats, tickets opened, tickets resolved. */
    private function trend(int $days): array
    {
        $dates = collect(range($days - 1, 0))->map(fn ($back) => today()->subDays($back));
        $count = fn ($query, string $column) => $query->where($column, '>=', $dates->first())->pluck($column)->countBy(fn ($at) => Carbon::parse($at)->toDateString());
        $series = [
            'chats' => $count(Conversation::query(), 'created_at'),
            'in' => $count(Ticket::query(), 'created_at'),
            'done' => $count(Ticket::query(), 'resolved_at'),
        ];

        return [
            'labels' => $dates->map(fn ($d) => $d->translatedFormat('j M'))->all(),
            'series' => array_map(fn ($byDay) => $dates->map(fn ($d) => $byDay[$d->toDateString()] ?? 0)->all(), $series),
        ];
    }

    /** A late ticket counts as late only, so the parts add up to the total. */
    private function ticketStatus(): array
    {
        $late = Ticket::overdue()->pluck('id');
        $by = Ticket::whereNotIn('id', $late)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return ['done' => (int) ($by['done'] ?? 0), 'open' => (int) ($by['open'] ?? 0), 'waiting' => (int) ($by['waiting'] ?? 0), 'late' => $late->count()];
    }

    private function team(Carbon $from, Collection $replied): Collection
    {
        $open = Conversation::where('status', '!=', 'done')->selectRaw('assigned_to, status, count(*) as n')->groupBy('assigned_to', 'status')->get();
        $done = Conversation::where('resolved_at', '>=', $from)->selectRaw('assigned_to, count(*) as n')->groupBy('assigned_to')->pluck('n', 'assigned_to');
        // 0 stands for "nobody" (a null assigned_to plucks to an empty key).
        $ids = $open->pluck('assigned_to')->merge($done->keys())->map(fn ($id) => (int) $id)->unique();
        $names = User::whereKey($ids->filter())->pluck('name', 'id');

        return $ids->map(function (int $id) use ($open, $done, $replied, $names) {
            $mine = $open->filter(fn ($r) => (int) $r->assigned_to === $id);
            $answered = $id ? $replied->where('assigned_to', $id) : collect();

            return [
                'name' => $names[$id] ?? __('Nobody'),
                'new' => (int) $mine->where('status', 'new')->sum('n'),
                'busy' => (int) $mine->where('status', '!=', 'new')->sum('n'),
                'done' => (int) ($done[$id ?: ''] ?? 0),
                'sla' => $answered->isEmpty() ? null : (int) round($answered->filter(fn ($c) => $this->minutes($c) <= self::SLA_MINUTES)->count() / $answered->count() * 100),
            ];
        })->sortByDesc(fn ($r) => $r['new'] + $r['busy'])->values();
    }

    private function latestTickets(): Collection
    {
        $tickets = Ticket::with('user.profile')->latest('id')->limit(5)->get();
        $chats = Conversation::with('user.profile')->whereKey($tickets->pluck('conversation_id')->filter())->get()->keyBy('id');

        return $tickets->each(fn ($t) => $t->setRelation('chat', $chats->get($t->conversation_id)));
    }

    private function activity(): Collection
    {
        $rows = Activity::with('user')->latest('id')->limit(6)->get();
        $chats = Conversation::with('user.profile')->whereKey($rows->pluck('conversation_id'))->get()->keyBy('id');

        return $rows->map(function ($a) use ($chats) {
            $chat = $chats->get($a->conversation_id);
            $who = $chat?->displayName() ?? __('Deleted chat');
            $by = $a->user?->name ?? 'Robot-SoundFresh';

            return ['at' => $a->created_at, 'chat' => $chat, 'action' => $a->action, 'text' => match ($a->action) {
                'created', 'received' => __('New message from :who', ['who' => $who]),
                'rated' => __(':who rated :n of 5', ['who' => $who, 'n' => $a->detail]),
                'reopened' => __(':who continued the chat', ['who' => $who]),
                'assigned' => __(':by assigned the chat with :who to :to', ['by' => $by, 'who' => $who, 'to' => $a->detail ?: __('Nobody')]),
                'status' => __(':by set the chat with :who to :s', ['by' => $by, 'who' => $who, 's' => __(Conversation::STATUSES[$a->detail][0] ?? (string) $a->detail)]),
                'priority' => __(':by changed the priority of :who', ['by' => $by, 'who' => $who]),
                'category' => __(':by changed the category of :who', ['by' => $by, 'who' => $who]),
                'ai_assigned' => __(':by handed :who to the AI', ['by' => $by, 'who' => $who]),
                'ai_stopped' => __(':by took :who over from the AI', ['by' => $by, 'who' => $who]),
                'ai_handoff' => __('AI could not answer :who', ['who' => $who]),
                default => $a->action.' · '.$who,
            }];
        });
    }
}
