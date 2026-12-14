import io
def edit(p,old,new,n=1):
    s=io.open(p,encoding='utf-8',newline='').read(); nl='\r\n' if '\r\n' in s else '\n'; s=s.replace('\r\n','\n')
    assert s.count(old)==n,(p,old[:70],s.count(old)); io.open(p,'w',encoding='utf-8',newline='').write(s.replace(old,new).replace('\n',nl))
R='app/Services/ReportService.php'
edit(R,"""    public static function recheck()
    {
        $count = DB::transaction(function () {""","""    /** Matches rows without an account again, in one report or in all of them. */
    public static function recheck(?int $reportId = null)
    {
        $count = DB::transaction(function () use ($reportId) {""")
edit(R,"""            $rows = ReportRow::where('status', 'incomplete')->get();""","""            $rows = ReportRow::where('status', 'incomplete')
                ->when($reportId, fn ($q) => $q->where('report_import_id', $reportId))->get();""")
edit(R,"""                if($track) {
                    $row->trackid   = $track->id;
                    $row->profileid = $track->profile->id;
                    $row->status = 'finalized';

                    if($row->batch->idr_rate && $track->profile->aggregator_rate) {
                        $row->rate                      = $track->profile->aggregator_rate;""","""                if($track) {
                    $row->trackid   = $track->id;
                    $row->profileid = $track->profile->id;
                    $row->status = 'finalized';

                    $rate = $track->profile->aggregatorRateFor($row->reporting_month);
                    if($row->batch->idr_rate && $rate) {
                        $row->rate                      = $rate;""")
C='app/Http/Controllers/Admin/Aggregator/ReportingController.php'
edit(C,"""    public function get_data(Request $request)""","""    public function recheckReport($id)
    {
        try {
            $report = ReportImport::findOrFail($id);
            $count = ReportService::recheck($report->id);

            return redirect()->back()->with('success', __(':count rows matched to an account.', ['count' => $count]));
        }
        catch (\\Throwable $th) {
            Log::error($th->getMessage(), ['stack' => $th->getTraceAsString()]);
            return redirect()->back()->withErrors(error_message($th));
        }
    }

    /** The tracks of one report that no account owns, as a CSV that Excel opens. */
    public function unowned($id)
    {
        $report = ReportImport::findOrFail($id);

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\\xEF\\xBB\\xBF");
            fputcsv($out, ['UPC', 'ISRC', __('Title'), __('Artist'), __('Release'), __('# of Rows'), __('UPC registered')]);
            foreach (self::unownedRows($report->id) as $r) {
                // Titles come from the aggregator file: keep the spreadsheet from running them as formulas.
                fputcsv($out, array_map(fn ($v) => preg_match('/^[=+\\-@\\t\\r]/', (string) $v) ? "'".$v : $v,
                    [$r->upc, $r->isrc, $r->track_title, $r->artist_name, $r->release_title, $r->total_rows, $r->upc_known ? __('Yes') : __('No')]));
            }
            fclose($out);
        }, 'unowned-'.$report->id.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private static function unownedRows(int $reportId)
    {
        $rows = ReportRow::where('report_import_id', $reportId)->where('status', 'incomplete')
            ->selectRaw('upc, isrc, MAX(track_title) as track_title, MAX(artist_name) as artist_name, MAX(release_title) as release_title, COUNT(*) as total_rows')
            ->groupBy('upc', 'isrc')->orderByDesc('total_rows')->get();
        // A registered UPC with an unknown ISRC usually means a typo in the track, not a foreign release.
        $known = DB::table('releases')->whereIn('upc', $rows->pluck('upc')->filter())->pluck('upc')->flip();

        return $rows->each(fn ($r) => $r->upc_known = $known->has($r->upc));
    }

    public function get_data(Request $request)""")
edit(C,"""        return view('admin.aggregator.reporting.show', compact('report','reps','total_revenue','total_views'));""","""        $unowned = self::unownedRows($report->id);

        return view('admin.aggregator.reporting.show', compact('report','reps','total_revenue','total_views','unowned'));""")
edit('routes/web/admin.php',"""                Route::get('{id}', [AggregatorReportingController::class, 'show'])->name('admin.releases.reporting.show');
""","""                Route::get('{id}', [AggregatorReportingController::class, 'show'])->name('admin.releases.reporting.show');
                Route::get('{id}/unowned', [AggregatorReportingController::class, 'unowned'])->name('admin.releases.reporting.unowned');
""")
edit('routes/web/admin.php',"""                    Route::put('{id}/rate', [AggregatorReportingController::class, 'rate'])->name('admin.releases.reporting.rate');
""","""                    Route::put('{id}/rate', [AggregatorReportingController::class, 'rate'])->name('admin.releases.reporting.rate');
                    Route::post('{id}/recheck', [AggregatorReportingController::class, 'recheckReport'])->name('admin.releases.reporting.recheck_one');
""")
edit('resources/views/admin/aggregator/reporting/show.blade.php',"""    <div class="table-responsive">
        <table class="table table-sm table-striped">""","""    @if ($unowned->isNotEmpty())
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
            <div>
                {{ __(':count UPC/ISRC in this report have no account.', ['count' => $unowned->count()]) }}
                @if ($wrong = $unowned->where('upc_known', true)->count())
                    <span class="text-warning">{{ __(':count of them have a registered UPC: check the ISRC.', ['count' => $wrong]) }}</span>
                @endif
            </div>
            <div class="d-flex gap-2">
                <a class="btn btn-outline-secondary btn-sm" href="{{ route('admin.releases.reporting.unowned', $report->id) }}">{{ __('Download list (Excel)') }}</a>
                @can('upload-reporting')
                    <form action="{{ route('admin.releases.reporting.recheck_one', $report->id) }}" method="POST" class="m-0">
                        @csrf
                        <button type="submit" class="btn btn-primary btn-sm">{{ __('Check UPC/ISRC again') }}</button>
                    </form>
                @endcan
            </div>
        </div>
    @endif

    <div class="table-responsive">
        <table class="table table-sm table-striped">""")
