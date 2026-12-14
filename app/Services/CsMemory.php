<?php

namespace App\Services;

use App\Models\Cs\Message;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** What staff have answered before: each pair is an artist's question and the reply they got. */
class CsMemory
{
    /** Anything that looks like it belongs to one account: e-mail, long number, money, link, attached details. */
    private const PERSONAL = '/@|\d[\d .\-]{5,}\d|\brp\.?\s?\d|https?:|judul (rilisan|publishing)|\bupc\b|\bisrc\b/i';

    /** @return Collection<int, array{q: string, a: string}> newest first, one per distinct answer */
    public static function pairs(int $limit = 300): Collection
    {
        $answers = Message::where('direction', 'out')->whereNotNull('sent_by')->where('status', 'sent')->whereNotNull('body')->latest('id')->limit($limit)->get();
        $questions = Message::whereIn('conversation_id', $answers->pluck('conversation_id')->unique())->where('direction', 'in')->whereNotNull('body')
            ->orderBy('id')->get(['id', 'conversation_id', 'body'])->groupBy('conversation_id');

        return $answers->map(fn ($a) => ['q' => (string) $questions->get($a->conversation_id)?->last(fn ($q) => $q->id < $a->id)?->body, 'a' => $a->body])
            ->filter(fn ($p) => mb_strlen($p['a']) >= 15)->unique('a')->values();
    }

    /**
     * Past answers to questions like this one, safe to show the AI: nothing that looks personal.
     * shortcut: matches on shared words over the last 300 replies; add a full-text index if that is not enough.
     */
    public static function similar(string $question, int $take = 5): Collection
    {
        $words = self::words($question);

        return self::pairs()
            ->reject(fn ($p) => preg_match(self::PERSONAL, $p['q'].' '.$p['a']))
            ->map(fn ($p) => $p + ['score' => count(array_intersect($words, self::words($p['q'])))])
            ->filter(fn ($p) => $p['score'] > 0)->sortByDesc('score')->take($take)->values();
    }

    private static function words(string $text): array
    {
        return array_values(array_unique(array_filter(preg_split('/[^\p{L}\p{N}]+/u', Str::lower($text)), fn ($w) => mb_strlen($w) > 3)));
    }
}
