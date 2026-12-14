import io,json
def load(p): return io.open(p,encoding='utf-8',newline='').read()
def edit(p,old,new,n=1):
    s=load(p); nl='\r\n' if '\r\n' in s else '\n'; s=s.replace('\r\n','\n')
    assert s.count(old)==n,(p,old[:70],s.count(old)); io.open(p,'w',encoding='utf-8',newline='').write(s.replace(old,new).replace('\n',nl))

# ---- share history
P='app/Models/User/Profile.php'
edit(P,"""class Profile extends Model
{""","""class Profile extends Model
{
    /** Month (Y-m-d) from which the next change of aggregator_rate applies; this month when not given. */
    public ?string $rateEffectiveFrom = null;

    /** Every change of the aggregator share is remembered with the month it starts from. */
    protected static function booted(): void
    {
        static::updating(function (Profile $profile) {
            $old = $profile->getOriginal('aggregator_rate');
            if (! $profile->isDirty('aggregator_rate') || $old === null || $profile->aggregator_rate === null) {
                return;
            }

            $history = fn () => DB::table('profile_rate_history')->where('profileid', $profile->id);
            if (! $history()->exists()) {
                $history()->insert(['profileid' => $profile->id, 'aggregator_rate' => $old, 'effective_from' => '2000-01-01', 'created_at' => now(), 'updated_at' => now()]);
            }
            $from = $profile->rateEffectiveFrom ?? now()->startOfMonth()->toDateString();
            $history()->where('effective_from', '>=', $from)->delete();
            $history()->insert(['profileid' => $profile->id, 'aggregator_rate' => $profile->aggregator_rate, 'effective_from' => $from, 'created_at' => now(), 'updated_at' => now()]);
        });
    }

    /** The aggregator share that applied in a reporting month. */
    public function aggregatorRateFor($month)
    {
        $this->rateHistory ??= DB::table('profile_rate_history')->where('profileid', $this->id)
            ->orderByDesc('effective_from')->get(['aggregator_rate', 'effective_from']);
        $month = substr((string) $month, 0, 10);
        $row = $this->rateHistory->first(fn ($r) => substr($r->effective_from, 0, 10) <= $month);

        return $row ? $row->aggregator_rate : $this->aggregator_rate;
    }

    private $rateHistory = null;
""")

R='app/Services/ReportService.php'
edit(R,"""                if($row->profile && $row->profile->aggregator_rate && $report->idr_rate) {""","""                $rate = $row->profile?->aggregatorRateFor($row->reporting_month);
                if($rate && $report->idr_rate) {""")
edit(R,"""                    $row->rate                      = $row->profile->aggregator_rate;""","""                    $row->rate                      = $rate;""")

C='app/Http/Controllers/Admin/UserController.php'
edit(C,"""            DB::transaction(function () use ($user, $request) {
                $user->profile->update([
                    'aggregator_rate'   => $request->aggregator_rate,""","""            DB::transaction(function () use ($user, $request) {
                $user->profile->rateEffectiveFrom = $request->filled('effective_from') ? $request->effective_from.'-01' : null;
                $user->profile->update([
                    'aggregator_rate'   => $request->aggregator_rate,""")
edit('app/Http/Requests/Admin/UpdateProfileRateRequest.php',"""            'aggregator_rate'   => 'required|integer|min:0|max:100',""","""            'aggregator_rate'   => 'required|integer|min:0|max:100',
            'effective_from'    => 'nullable|date_format:Y-m',""")
edit('resources/views/admin/user/edit.blade.php',"""                        <div class="col-lg-12">
                            <div class="row">
                                <div class="col-md-3">
                                    <label class="form-label">{{ __('Publishing Share Rate') }}</label>""","""                        <div class="col-lg-12">
                            <div class="row">
                                <div class="col-md-3">
                                    <label class="form-label" for="effective_from">{{ __('New share applies from reporting month') }}</label>
                                </div>
                                <div class="col-md-3">
                                    <input type="month" class="form-control" name="effective_from" id="effective_from" value="{{ old('effective_from', now()->format('Y-m')) }}">
                                </div>
                                <div class="col-md-6 small text-muted">
                                    @foreach (\\Illuminate\\Support\\Facades\\DB::table('profile_rate_history')->where('profileid', $user->profile->id)->orderByDesc('effective_from')->get() as $h)
                                        <div>{{ $h->aggregator_rate }}% — {{ $h->effective_from === '2000-01-01' ? __('before that') : \\Carbon\\Carbon::parse($h->effective_from)->translatedFormat('F Y') }}</div>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                        <div class="col-lg-12">
                            <div class="row">
                                <div class="col-md-3">
                                    <label class="form-label">{{ __('Publishing Share Rate') }}</label>""")

# ---- currency
edit('app/Models/Reporting/ReportImport.php',"""        'source',
""","""        'source',
        'currency',
""")
edit(R,"public static function import($file, $source, $sheetname, string $period, ?string $existing = null)","public static function import($file, $source, $sheetname, string $period, ?string $existing = null, string $currency = 'EUR')")
edit(R,"DB::transaction(function () use ($file, $source, $sheetname, $period, $existing) {","DB::transaction(function () use ($file, $source, $sheetname, $period, $existing, $currency) {")
edit(R,"""            $content = SELF::resolvePeriod(""","""            SELF::checkCurrency($content, $currency);
            $content = SELF::resolvePeriod(""")
edit(R,"""                'sheet'             => $sheetname,
""","""                'sheet'             => $sheetname,
                'currency'          => $currency,
                // Rupiah needs no exchange rate.
                'idr_rate'          => $currency === 'IDR' ? 1 : null,
""")
edit(R,"""    /**
     * The rows of an upload that may be stored""","""    /** A file that names its own currency must agree with the one chosen, and hold only one. */
    public static function checkCurrency(array $content, string $currency): void
    {
        $named = array_values(array_unique(array_filter(array_map(fn ($r) => strtoupper(trim((string) ($r['currency_code'] ?? ''))), $content))));
        if ($named && $named !== [$currency]) {
            throw new \\Exception(__('The file is in :found, not :chosen.', ['found' => implode(', ', $named), 'chosen' => $currency]));
        }
    }

    /**
     * The rows of an upload that may be stored""")
C='app/Http/Controllers/Admin/Aggregator/ReportingController.php'
edit(C,"ReportService::import($file, $source, $sheet, $period, $request->input('existing'));","ReportService::import($file, $source, $sheet, $period, $request->input('existing'), $request->input('currency'));")
edit(C,"""        $request->validate([
            'idr_rate' => 'nullable',
        ]);""","""        $request->validate([
            'idr_rate' => 'nullable|numeric|gt:0',
        ]);""")
edit(C,"""            $rate   = $request->input('idr_rate');
""","""            $rate   = $report->currency === 'IDR' ? 1 : $request->input('idr_rate');
""")
edit('app/Http/Requests/Admin/UploadReportRequest.php',"""            'existing'  => 'nullable|in:append,replace',""","""            'existing'  => 'nullable|in:append,replace',
            'currency'  => 'required|in:IDR,USD,EUR',""")
V='resources/views/admin/aggregator/reporting/index.blade.php'
edit(V,"""                        <div class="row g-2 mb-3">
                            <div class="col-7">""","""                        <div class="mb-3">
                            <label for="report-currency" class="form-label">{{ __('Currency') }}</label>
                            <select name="currency" id="report-currency" class="form-select" required>
                                <option value="">{{ __('Choose currency') }}</option>
                                @foreach (['IDR' => 'Rupiah (IDR)', 'USD' => 'Dollar (USD)', 'EUR' => 'Euro (EUR)'] as $code => $name)
                                    <option value="{{ $code }}" @selected(old('currency') === $code)>{{ $name }}</option>
                                @endforeach
                            </select>
                            <div class="form-text">{{ __('Rupiah reports need no exchange rate.') }}</div>
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-7">""")
S='resources/views/admin/aggregator/reporting/show.blade.php'
s=load(S).replace('\r\n','\n')
s=s.replace("{{ __('EUR to IDR') }}","{{ __(':currency to IDR', ['currency' => $report->currency ?? 'EUR/USD']) }}")
s=s.replace("""                @can('upload-reporting')
                                    <form action="{{ route('admin.releases.reporting.rate', $report->id) }}\"""","""                @if ($report->currency === 'IDR')
                                    <h4 class="mb-0" style="height: 30px;">Rupiah</h4>
                                    <p class="mb-0">{{ __('No exchange rate needed') }}</p>
                                @elsecan('upload-reporting')
                                    <form action="{{ route('admin.releases.reporting.rate', $report->id) }}\"""")
s=s.replace("""                                    </div>
                                @endcan
                            @endif""","""                                    </div>
                                @endif
                            @endif""")
io.open(S,'w',encoding='utf-8',newline='').write(s)
