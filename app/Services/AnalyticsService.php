<?php

namespace App\Services;

use App\Models\Release;
use App\Models\Track;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Platform-wide figures for the admin Analytics page. Read-only; every number comes
 * from the report aggregates, releases, profiles and publishings that already exist.
 */
class AnalyticsService
{
    public const RANGES = ['6', '12', 'ytd', 'all'];

    public function build(string $range): array
    {
        $range = in_array($range, self::RANGES, true) ? $range : '6';
        $last = DB::table('report_aggregate_monthly')->max('sales_month');
        $to = $last ? Carbon::parse($last)->startOfMonth() : now()->startOfMonth();
        $from = match ($range) {
            '12' => $to->copy()->subMonths(11),
            'ytd' => $to->copy()->startOfYear(),
            'all' => null,
            default => $to->copy()->subMonths(5),
        };
        $months = $from ? (int) $from->diffInMonths($to) + 1 : null;
        $prev = $from ? [$from->copy()->subMonths($months), $from->copy()->subMonth()] : null;

        $sum = fn (?array $window) => DB::table('report_aggregate_monthly')
            ->when($window, fn ($q) => $q->whereBetween('sales_month', [$window[0]->toDateString(), $window[1]->copy()->endOfMonth()->toDateString()]))
            ->selectRaw('COALESCE(SUM(quantity),0) streams, COALESCE(SUM(rupiah_exact),0) total, COALESCE(SUM(client_rupiah_exact),0) user, COALESCE(SUM(aggregator_rupiah_exact),0) system')
            ->first();
        $window = $from ? [$from, $to] : null;
        $now = $sum($window);
        $before = $prev ? $sum($prev) : null;
        $delta = fn (float $a, ?float $b) => $b ? round(($a - $b) / $b * 100, 1) : null;
        $per1000 = fn ($row) => $row->streams > 0 ? round($row->total / $row->streams * 1000) : 0;

        $scoped = fn (string $table) => DB::table($table)
            ->when($window, fn ($q) => $q->whereBetween('sales_month', [$from->toDateString(), $to->copy()->endOfMonth()->toDateString()]));
        $money = 'COALESCE(SUM(quantity),0) streams, COALESCE(SUM(rupiah_exact),0) total, COALESCE(SUM(client_rupiah_exact),0) user, COALESCE(SUM(aggregator_rupiah_exact),0) system';

        $monthly = $scoped('report_aggregate_monthly')->selectRaw("DATE_FORMAT(sales_month,'%Y-%m') ym, $money")
            ->groupBy('ym')->orderBy('ym')->get()->map(fn ($r) => [
                'label' => Carbon::createFromFormat('!Y-m', $r->ym)->locale(app()->getLocale())->isoFormat('MMM YY'),
                'streams' => (int) $r->streams, 'total' => (float) $r->total, 'user' => (float) $r->user, 'system' => (float) $r->system,
            ])->when(!$from, fn ($c) => $c->slice(-24))->values();
        $platforms = $scoped('report_aggregate_platforms')->selectRaw("platform name, $money")->groupBy('platform')->orderByDesc('streams')->limit(8)->get();
        $countries = $scoped('report_aggregate_countries')->selectRaw("country name, $money")->groupBy('country')->orderByDesc('streams')->limit(8)->get()
            ->each(fn ($row) => $row->name = \App\Helpers\CountryMatcher::name($row->name));
        $artists = $scoped('report_aggregate_artists')->selectRaw("artist_name name, $money")->groupBy('artist_name')->orderByDesc('streams')->limit(5)->get();
        $topTracks = $scoped('report_aggregate_tracks as r')->join('tracks', 'tracks.id', '=', 'r.trackid')
            ->selectRaw('tracks.title name, COALESCE(SUM(r.quantity),0) streams, COALESCE(SUM(r.rupiah_exact),0) total')
            ->groupBy('tracks.id', 'tracks.title')->orderByDesc('streams')->limit(5)->get();

        // Catalogue: the statuses that matter for distribution (rejected and draft are left out).
        $byStatus = Release::query()->selectRaw('status, COUNT(*) n')->groupBy('status')->pluck('n', 'status');
        $catalog = collect(['pending', 'revision', 'review', 'uploading', 'released'])->mapWithKeys(fn ($s) => [$s => (int) $byStatus->get($s, 0)]);
        $stuck = (int) $catalog['pending'] + (int) $catalog['revision'];

        $profiles = DB::table('user_profiles');
        $verified = (clone $profiles)->where('status', 'verified')->count();
        $registered = (clone $profiles)->count();
        $features = [
            'aggregator' => (clone $profiles)->where('feature_aggregator', 1)->count(),
            'publishing' => (clone $profiles)->where('feature_publishing', 1)->count(),
            'mcn' => (clone $profiles)->where('feature_mcn', 1)->count(),
        ];
        $company = (clone $profiles)->where('is_company', 1)->count();
        $cut = now()->subDays(90);
        $releasedEver = (int) DB::table('releases')->where('status', 'released')->distinct()->count('profileid');
        $active90 = (int) DB::table('releases')->where('created_at', '>=', $cut)->distinct()->count('profileid');
        $inactive = (int) (clone $profiles)->where('status', 'verified')->where('feature_aggregator', 1)
            ->whereNotExists(fn ($q) => $q->from('releases')->whereColumn('releases.profileid', 'user_profiles.id')->where('releases.created_at', '>=', $cut))->count();
        $newUsers = $this->lastMonths(DB::table('user_profiles'));

        $pubStatus = DB::table('publishings')->selectRaw('status, COUNT(*) n')->groupBy('status')->pluck('n', 'status');
        $pubTotal = (int) $pubStatus->sum();
        $pubDone = (int) $pubStatus->get('completed', 0);
        $pubMonthly = $this->lastMonths(DB::table('publishings'));

        $unsettled = DB::table('report_rows')->whereIn('status', ['pending', 'missmatch'])
            ->selectRaw('COUNT(*) n, COALESCE(SUM(rupiah),0) amount')->first();

        $data = [
            'range' => ['key' => $range, 'from' => $from?->format('Y-m'), 'to' => $to->format('Y-m'), 'months' => $months],
            'revenue' => [
                'streams' => (int) $now->streams, 'total' => (float) $now->total, 'user' => (float) $now->user, 'system' => (float) $now->system,
                'systemShare' => $now->total > 0 ? round($now->system / $now->total * 100, 1) : 0,
                'per1000' => $per1000($now),
                'change' => ['streams' => $delta($now->streams, $before?->streams), 'total' => $delta($now->total, $before?->total),
                    'user' => $delta($now->user, $before?->user), 'system' => $delta($now->system, $before?->system),
                    'per1000' => $delta($per1000($now), $before ? $per1000($before) : null)],
            ],
            'monthly' => $monthly,
            'platforms' => $platforms, 'countries' => $countries, 'artists' => $artists, 'topTracks' => $topTracks,
            'catalog' => ['status' => $catalog, 'tracks' => Track::count(), 'albums' => Release::where('type', 'album')->count(), 'stuck' => $stuck],
            'users' => ['registered' => $registered, 'verified' => $verified, 'pending' => max(0, $registered - $verified), 'personal' => $registered - $company, 'company' => $company, 'features' => $features,
                'inactive90' => $inactive, 'newPerMonth' => $newUsers, 'locations' => $this->locations()],
            'publishing' => ['total' => $pubTotal, 'completed' => $pubDone, 'status' => $pubStatus,
                'completion' => $pubTotal ? round($pubDone / $pubTotal * 100, 1) : 0,
                'penetration' => $features['aggregator'] ? round($features['publishing'] / $features['aggregator'] * 100, 1) : 0,
                'perMonth' => $pubMonthly],
            'unsettled' => ['reports' => (int) $unsettled->n, 'amount' => (float) $unsettled->amount],
            'funnel' => ['registered' => $registered, 'verified' => $verified, 'released' => $releasedEver, 'publishing' => $features['publishing'], 'active90' => $active90],
        ];
        // Insights are a weekly edition: built on the first visit of each week, so no cron is needed.
        $weekly = Cache::remember('analytics.weekly.'.$range.'.'.app()->getLocale().'.'.now()->format('o-W'), now()->endOfWeek(),
            fn () => ['insights' => array_merge($this->weeklyInsights(), $this->insights($data)), 'targets' => $this->targets($data), 'plan' => $this->contentPlan($data), 'at' => now()->toDateTimeString()]);
        $data['insights'] = $weekly['insights'];
        $data['targets'] = $weekly['targets'];
        $data['plan'] = $weekly['plan'];
        $data['insightsAt'] = Carbon::parse($weekly['at']);

        return $data;
    }

    /** Counts per month for the last six months, oldest first. */
    /**
     * Where users live, top 10 per level. Newer profiles store region codes, older ones free text.
     *
     * @return array<string, array{top: array<string, int>, blank: int}>
     */
    private function locations(): array
    {
        $rows = DB::table('user_profiles')->selectRaw('country, provinceid, state, cityid, city, COUNT(*) n')
            ->groupBy('country', 'provinceid', 'state', 'cityid', 'city')->get();
        // The region table is imported from database/sql, not created by a migration.
        $names = Schema::hasTable('wilayah')
            ? DB::table('wilayah')->whereIn('kode', $rows->pluck('provinceid')->merge($rows->pluck('cityid'))->filter()->unique())->pluck('nama', 'kode')
            : collect();
        $levels = [
            'country' => fn ($r) => $r->country ? (\Locale::getDisplayRegion('-'.$r->country, app()->getLocale()) ?: $r->country) : '',
            'province' => fn ($r) => $names->get($r->provinceid) ?? $r->state,
            'city' => fn ($r) => $names->get($r->cityid) ?? $r->city,
        ];

        return array_map(function ($name) use ($rows) {
            $counts = [];
            $blank = 0;
            foreach ($rows as $row) {
                $label = trim((string) $name($row));
                if ($label === '' || $label === '-') {
                    $blank += $row->n;

                    continue;
                }
                $counts[$label] = ($counts[$label] ?? 0) + $row->n;
            }
            arsort($counts);

            return ['top' => array_slice($counts, 0, 10, true), 'blank' => $blank];
        }, $levels);
    }

    private function lastMonths($query): array
    {
        $rows = $query->where('created_at', '>=', now()->startOfMonth()->subMonths(5))
            ->selectRaw("DATE_FORMAT(created_at,'%Y-%m') ym, COUNT(*) n")->groupBy('ym')->pluck('n', 'ym');

        return collect(range(5, 0))->map(function ($back) use ($rows) {
            $m = now()->startOfMonth()->subMonths($back);

            return ['label' => $m->locale(app()->getLocale())->isoFormat('MMM YY'), 'n' => (int) ($rows[$m->format('Y-m')] ?? 0)];
        })->all();
    }

    /** Plain-rule findings, tagged by service. level: good | warn | info. */
    private function insights(array $d): array
    {
        $r = $d['revenue'];
        $out = [];
        // by-reference closure: an arrow fn would add to a copy of $out
        $add = function (string $service, string $level, string $title, string $text, string $tag) use (&$out) { $out[] = compact('service', 'level', 'title', 'text', 'tag'); };
        $fmt = fn ($n) => number_format($n, 0, ',', '.');
        $pct = fn ($n) => str_replace('.', ',', (string) $n).'%';

        if ($r['change']['streams'] !== null && $r['streams'] >= 100) { // tiny volumes swing wildly
            $add('aggregator', $r['change']['streams'] >= 0 ? 'good' : 'warn', __('Streams :dir :pct', ['dir' => $r['change']['streams'] >= 0 ? __('up') : __('down'), 'pct' => $pct(abs($r['change']['streams']))]), __(':n streams in the selected period.', ['n' => $fmt($r['streams'])]), __('Growth'));
        }
        if ($r['change']['per1000'] !== null && $r['change']['per1000'] < 0) {
            $add('aggregator', 'warn', __('Revenue per 1,000 streams fell :pct', ['pct' => $pct(abs($r['change']['per1000']))]), __('Now Rp :n per 1,000 streams.', ['n' => $fmt($r['per1000'])]), __('Revenue'));
        }
        if ($r['total'] > 0) {
            $add('aggregator', 'info', __('SoundFresh share is :pct of revenue', ['pct' => $pct($r['systemShare'])]), __('Rp :s of Rp :t.', ['s' => $fmt($r['system']), 't' => $fmt($r['total'])]), __('Take rate'));
        }
        $top = $d['platforms']->first();
        if ($top && $r['streams'] > 0) {
            $add('aggregator', 'info', __(':p carries :pct of streams', ['p' => $top->name, 'pct' => $pct(round($top->streams / $r['streams'] * 100, 1))]), __('Concentration on one platform is a risk if its payouts change.'), __('Platform'));
        }
        $country = $d['countries']->first();
        if ($country && $r['streams'] > 0) {
            $add('aggregator', 'info', __(':c is :pct of streams', ['c' => $country->name, 'pct' => $pct(round($country->streams / $r['streams'] * 100, 1))]), __('Other countries are the room to grow.'), __('Region'));
        }
        if ($d['unsettled']['reports'] > 0) {
            $add('aggregator', 'warn', __(':n report rows not settled', ['n' => $fmt($d['unsettled']['reports'])]), __('Rp :n waiting to be matched to artists.', ['n' => $fmt($d['unsettled']['amount'])]), __('Finance'));
        }
        if ($d['catalog']['stuck'] > 0) {
            $add('aggregator', 'warn', __(':n releases held up', ['n' => $fmt($d['catalog']['stuck'])]), __('Pending and Revision releases delay revenue.'), __('Operations'));
        }
        if ($d['users']['inactive90'] > 0) {
            $add('aggregator', 'warn', __(':n artists without a release in 90 days', ['n' => $fmt($d['users']['inactive90'])]), __('Re-engage them before they move to another aggregator.'), __('Retention'));
        }
        $add('publishing', $d['publishing']['penetration'] < 50 ? 'warn' : 'good', __('Publishing used by :pct of aggregator artists', ['pct' => $pct($d['publishing']['penetration'])]), __(':a of :b artists.', ['a' => $fmt($d['users']['features']['publishing']), 'b' => $fmt($d['users']['features']['aggregator'])]), __('Penetration'));
        if ($d['publishing']['total'] > 0) {
            $add('publishing', $d['publishing']['completion'] >= 60 ? 'good' : 'warn', __(':pct of requests completed', ['pct' => $pct($d['publishing']['completion'])]), __(':a of :b requests.', ['a' => $fmt($d['publishing']['completed']), 'b' => $fmt($d['publishing']['total'])]), __('Service'));
        }
        $queue = (int) ($d['publishing']['status']['pending'] ?? 0) + (int) ($d['publishing']['status']['review'] ?? 0);
        if ($queue > 0) {
            $add('publishing', 'info', __(':n requests in the queue', ['n' => $fmt($queue)]), __('Pending and under review.'), __('Queue'));
        }
        $drafts = (int) ($d['publishing']['status']['draft'] ?? 0);
        if ($drafts > 0) {
            $add('publishing', 'warn', __(':n drafts not submitted', ['n' => $fmt($drafts)]), __('Remind artists to finish their split sheet.'), __('Conversion'));
        }

        foreach ($this->moreInsights($d) as $row) {
            $add(...$row);
        }

        return $out;
    }

    /**
     * What happened in the last 7 days against the 7 days before.
     *
     * @return list<array{service: string, level: string, title: string, text: string, tag: string}>
     */
    private function weeklyInsights(): array
    {
        $now = now();
        $count = fn (string $table, int $from, int $to) => DB::table($table)
            ->where('created_at', '>=', $now->copy()->subDays($from))->where('created_at', '<', $now->copy()->subDays($to))->count();
        $out = [];
        foreach ([
            ['aggregator', 'user_profiles', __('new users this week')],
            ['aggregator', 'releases', __('new releases this week')],
            ['publishing', 'publishings', __('new publishing requests this week')],
        ] as [$service, $table, $what]) {
            $last = $count($table, 7, 0);
            $before = $count($table, 14, 7);
            $out[] = ['service' => $service, 'level' => $last > $before ? 'good' : ($last < $before ? 'warn' : 'info'),
                'title' => number_format($last, 0, ',', '.').' '.$what,
                'text' => __('The week before: :n.', ['n' => number_format($before, 0, ',', '.')]), 'tag' => __('This week')];
        }

        return $out;
    }

    /** @return list<array{0: string, 1: string, 2: string, 3: string, 4: string}> service, level, title, text, tag */
    private function moreInsights(array $d): array
    {
        $r = $d['revenue'];
        $fmt = fn ($n) => number_format((float) $n, 0, ',', '.');
        $pct = fn ($part, $whole) => str_replace('.', ',', (string) ($whole > 0 ? round($part / $whole * 100, 1) : 0)).'%';
        $list = fn ($rows) => $rows->map(fn ($row) => $row->name.' ('.$pct($row->streams, $r['streams']).')')->implode(', ');
        $out = [];

        if ($r['change']['total'] !== null) {
            $out[] = ['aggregator', $r['change']['total'] >= 0 ? 'good' : 'warn', __('Total revenue Rp :n', ['n' => $fmt($r['total'])]),
                __(':pct against the previous period.', ['pct' => ($r['change']['total'] >= 0 ? '+' : '-').str_replace('.', ',', (string) abs($r['change']['total'])).'%']), __('Revenue')];
        }
        $best = $d['monthly']->sortByDesc('streams')->first();
        if ($best && $best['streams'] > 0) {
            $out[] = ['aggregator', 'info', __('Best month: :m', ['m' => $best['label']]), __(':n streams and Rp :t.', ['n' => $fmt($best['streams']), 't' => $fmt($best['total'])]), __('Trend')];
        }
        if ($r['streams'] > 0 && $d['platforms']->isNotEmpty()) {
            $out[] = ['aggregator', 'info', __('Top 3 platforms'), $list($d['platforms']->take(3)), __('Platform')];
        }
        if ($r['streams'] > 0 && $d['countries']->isNotEmpty()) {
            $out[] = ['aggregator', 'info', __('Top 3 listener countries'), $list($d['countries']->take(3)), __('Region')];
        }
        if ($artist = $d['artists']->first()) {
            $out[] = ['aggregator', 'info', __('Top artist: :a', ['a' => $artist->name]), __(':n streams, :pct of the total.', ['n' => $fmt($artist->streams), 'pct' => $pct($artist->streams, $r['streams'])]), __('Artist')];
        }
        if ($track = $d['topTracks']->first()) {
            $out[] = ['aggregator', 'info', __('Top track: :t', ['t' => $track->name]), __(':n streams, :pct of the total.', ['n' => $fmt($track->streams), 'pct' => $pct($track->streams, $r['streams'])]), __('Catalog')];
        }
        $c = $d['catalog'];
        $out[] = ['aggregator', 'info', __(':n releases published', ['n' => $fmt($c['status']['released'])]),
            __(':t tracks and :a albums. :q in review or uploading.', ['t' => $fmt($c['tracks']), 'a' => $fmt($c['albums']), 'q' => $fmt($c['status']['review'] + $c['status']['uploading'])]), __('Catalog')];
        $u = $d['users'];
        $out[] = ['aggregator', 'info', __(':n registered users', ['n' => $fmt($u['registered'])]),
            __(':p personal and :c company. :v verified.', ['p' => $fmt($u['personal']), 'c' => $fmt($u['company']), 'v' => $pct($u['verified'], $u['registered'])]), __('Users')];
        foreach ([['country', __('Most users by country')], ['province', __('Most users by province')], ['city', __('Most users by city')]] as [$level, $title]) {
            $top = array_slice($u['locations'][$level]['top'], 0, 3, true);
            if ($top) {
                $out[] = ['aggregator', 'info', $title, implode(', ', array_map(fn ($place, $n) => $place.' ('.$fmt($n).')', array_keys($top), $top)), __('Users')];
            }
        }
        $f = $d['funnel'];
        $out[] = ['aggregator', $f['released'] * 2 >= $f['verified'] ? 'good' : 'warn', __(':pct of verified users have released', ['pct' => $pct($f['released'], $f['verified'])]),
            __(':a released at least once, :b in the last 90 days.', ['a' => $fmt($f['released']), 'b' => $fmt($f['active90'])]), __('Activation')];
        $pub = $d['publishing'];
        if ($pub['total'] > 0) {
            $month = collect($pub['perMonth']);
            $out[] = ['publishing', 'info', __(':n publishing requests in total', ['n' => $fmt($pub['total'])]),
                __(':a this month, :b last month.', ['a' => $fmt($month->last()['n'] ?? 0), 'b' => $fmt($month->slice(-2, 1)->first()['n'] ?? 0)]), __('Trend')];
            $failed = (int) $pub['status']->get('rejected', 0) + (int) $pub['status']->get('cancelled', 0) + (int) $pub['status']->get('expired', 0);
            $out[] = ['publishing', $failed * 10 > $pub['total'] ? 'warn' : 'good', __(':pct of requests did not go through', ['pct' => $pct($failed, $pub['total'])]),
                __(':n rejected, cancelled or expired.', ['n' => $fmt($failed)]), __('Quality')];
        }

        return $out;
    }

    /**
     * This week's content plan, built from the figures. Ideas rotate by week number so they do not repeat at once.
     *
     * @return array<string, list<array{day: string, channel: string, format: string, idea: string, goal: string}>>
     */
    private function contentPlan(array $d): array
    {
        $week = (int) now()->format('W');
        $none = __('a featured one');
        $v = [
            'artist' => $d['artists']->first()->name ?? $none,
            'track' => $d['topTracks']->first()->name ?? $none,
            'platform' => $d['platforms']->first()->name ?? $none,
            'country' => $d['countries']->first()->name ?? $none,
            'city' => array_key_first($d['users']['locations']['city']['top']) ?? $none,
            'inactive' => number_format($d['users']['inactive90'], 0, ',', '.'),
            'stuck' => number_format($d['catalog']['stuck'], 0, ',', '.'),
            'drafts' => number_format((int) ($d['publishing']['status']['draft'] ?? 0), 0, ',', '.'),
        ];
        $pick = fn (array $pool, int $slot) => $pool[($week + $slot) % count($pool)];
        $start = now()->startOfWeek();
        $build = function (array $slots) use ($v, $pick, $start) {
            $rows = [];
            foreach ($slots as $i => [$offset, $channel, $format, $pool, $goal]) {
                $rows[] = [
                    'day' => $start->copy()->addDays($offset)->locale(app()->getLocale())->isoFormat('dddd, D MMM'),
                    'channel' => __($channel), 'format' => __($format), 'idea' => __($pick($pool, $i), $v), 'goal' => __($goal),
                ];
            }

            return $rows;
        };

        return [
            'social' => $build([
                [0, 'Instagram', 'Carousel', ['5 things to prepare before releasing a song', 'How royalties flow from :platform to the artist', 'Cover art rules that get releases approved', 'Release timeline: what to do 4 weeks before'], 'Education'],
                [1, 'TikTok', 'Short video', ['30 seconds with :track: tell the story behind the song', 'Before and after: from demo to released track', 'One mistake that delays a release', 'A day in the life of an independent artist'], 'Reach'],
                [2, 'Instagram', 'Story + poll', ['Poll: which platform do you listen on most?', 'Ask artists what blocks their next release', 'Quiz: what is a split sheet?', 'Vote for this week\'s favourite new release'], 'Engagement'],
                [3, 'YouTube Shorts', 'Short video', ['Publishing explained in one minute', 'What is a songwriter\'s right, in plain words', 'How to read your royalty report', 'Why metadata matters'], 'Education'],
                [4, 'Instagram + TikTok', 'Artist spotlight', ['New Music Friday: spotlight on :artist', 'This week\'s releases from SoundFresh artists', 'Artist story: how :artist reaches listeners', 'Listener favourite of the week: :track'], 'Loyalty'],
                [5, 'WhatsApp Channel', 'Broadcast', ['Weekly recap and next week\'s release schedule', 'Tips: pitch your song before release day', 'Reminder: complete your profile and documents', 'Share the newest SoundFresh article'], 'Retention'],
            ]),
            'marketing' => $build([
                [0, 'Email / WhatsApp', 'Campaign', ['Win back :inactive artists without a release in 90 days', 'Remind artists to finish :drafts publishing drafts', 'Help fix :stuck held-up releases', 'Invite verified users to publish their first release'], 'Activation'],
                [1, 'Meta + TikTok Ads', 'Paid test', ['Small test ad for musicians in :city', 'Retarget website visitors who did not register', 'Compare two hooks: free distribution vs royalty reports', 'Lookalike audience from active artists'], 'Acquisition'],
                [2, 'Website / SEO', 'Article', ['Article: how to release a song on :platform', 'Article: royalties for songwriters', 'Article: split sheet guide with examples', 'Article: planning a release calendar'], 'Organic traffic'],
                [3, 'Community', 'Partnership', ['Contact one music community or campus in :city', 'Offer a free release clinic to local studios', 'Find a music school partner for a publishing class', 'Invite a producer collective to register together'], 'Partnership'],
                [4, 'Internal', 'Review', ['Check sign-ups, releases and campaign cost against last week', 'Review which post brought the most sign-ups', 'Plan content for listeners in :country and nearby markets', 'Collect artist questions for next week\'s content'], 'Measurement'],
            ]),
        ];
    }

    /** Rule-based suggested targets: +10% on the monthly averages, half the held-up releases, +10 points on publishing. */
    private function targets(array $d): array
    {
        $fmt = fn ($n) => number_format($n, 0, ',', '.');
        $pct = fn ($n) => str_replace('.', ',', (string) $n).'%';
        $months = max(1, $d['monthly']->count());
        $streams = (int) round($d['revenue']['streams'] / $months);
        $system = (int) round($d['revenue']['system'] / $months);
        $stuck = (int) $d['catalog']['stuck'];
        $pen = (float) $d['publishing']['penetration'];
        $done = (float) $d['publishing']['completion'];
        $rows = [
            [__('Streams per month'), 'aggregator', $fmt($streams), $fmt(round($streams * 1.1))],
            [__('System revenue per month'), 'aggregator', 'Rp '.$fmt($system), 'Rp '.$fmt(round($system * 1.1))],
            [__('Releases held up (Pending + Revision)'), 'aggregator', $fmt($stuck), $fmt((int) ceil($stuck / 2))],
            [__('Publishing penetration'), 'publishing', $pct($pen), $pct(min(100, $pen + 10))],
        ];
        if ($d['publishing']['total'] > 0) {
            $rows[] = [__('Publishing requests completed'), 'publishing', $pct($done), $pct(min(100, round($done + 10, 1)))];
        }

        return $rows;
    }
}
