import io,json,re
def load(p): return io.open(p,encoding='utf-8',newline='').read()
def edit(p,old,new,n=1):
    s=load(p); nl='\r\n' if '\r\n' in s else '\n'; s=s.replace('\r\n','\n')
    assert s.count(old)==n,(p,old[:60],s.count(old)); io.open(p,'w',encoding='utf-8',newline='').write(s.replace(old,new).replace('\n',nl))

# ---- test: the period rules replace the old repeat check
p='tests/Feature/FollowUpSettlementTest.php'
s=load(p)
a=s.index('    public function test_a_report_uploaded_again_is_recognised')
b=s.index('    public function test_the_review_screen_and_list_say_what_is_late')
s=s[:a]+r'''    private function line(float $amount, string $isrc, string $month = '2026-06-01'): array
    {
        return ['isrc' => $isrc, 'platform' => 'Spotify', 'region' => 'ID', 'reporting_month' => $month, 'sales_month' => '2026-06-01', 'quantity' => 1, 'net_revenue' => $amount];
    }

    private function refused(callable $upload): string
    {
        try {
            $upload();
        } catch (\Exception $e) {
            return $e->getMessage();
        }
        $this->fail('The upload was accepted.');
    }

    public function test_the_chosen_period_must_match_the_file(): void
    {
        $message = $this->refused(fn () => ReportService::resolvePeriod([$this->line(1, 'X9', '2026-05-01')], 'lokamusik', '2026-06'));

        $this->assertStringContainsString('2026-05', $message);
    }

    public function test_a_second_report_for_the_same_month_needs_a_decision(): void
    {
        $this->row(100000, 'X1');
        $file = [$this->line(100000, 'X1'), $this->line(5000, 'X2')];

        $this->assertStringContainsString('juni.xlsx', $this->refused(fn () => ReportService::resolvePeriod($file, 'lokamusik', '2026-06')));
        // another aggregator, same month: nothing to decide
        $this->assertCount(2, ReportService::resolvePeriod($file, 'soundon', '2026-06'));
    }

    public function test_a_follow_up_report_adds_only_the_new_rows(): void
    {
        $this->row(100000, 'X1');
        // the same line twice in the new file, once stored: the extra one is new
        $rows = ReportService::resolvePeriod([$this->line(100000, 'X1'), $this->line(100000, 'X1'), $this->line(5000, 'X2')], 'lokamusik', '2026-06', 'append');

        $this->assertSame(['X1', 'X2'], array_column($rows, 'isrc'));
        $this->assertNotEmpty($this->refused(fn () => ReportService::resolvePeriod([$this->line(100000, 'X1')], 'lokamusik', '2026-06', 'append')));
    }

    public function test_replace_removes_the_old_report_only_before_it_is_paid(): void
    {
        $this->row(100000, 'X1');
        DB::table('report_rows')->update(['generated' => true]);
        $this->refused(fn () => ReportService::resolvePeriod([$this->line(90000, 'X1')], 'lokamusik', '2026-06', 'replace'));
        $this->assertSame(1, DB::table('report_imports')->count());

        DB::table('report_rows')->update(['generated' => false]);
        $this->assertCount(1, ReportService::resolvePeriod([$this->line(90000, 'X1')], 'lokamusik', '2026-06', 'replace'));
        $this->assertSame(0, DB::table('report_imports')->count());
    }

    public function test_the_report_page_shows_which_months_are_uploaded(): void
    {
        $this->row(100000, 'X1');
        $role = \App\Models\Access\Role::create(['name' => 'R'.uniqid(), 'description' => 'Test']);
        foreach (['view-releases', 'view-reporting', 'upload-reporting'] as $slug) {
            $role->permissions()->attach(\App\Models\Access\Permission::firstOrCreate(['slug' => $slug], ['name' => $slug, 'description' => '', 'category' => 'test'])->id);
        }
        $admin = User::factory()->create(['email_verified_at' => now()]);
        $admin->roles()->attach($role);

        $this->actingAs($admin)->get(route('admin.releases.reporting.index'))->assertOk()
            ->assertSee('name="month"', false)->assertSee('name="existing"', false)->assertSee('id="periods"', false);
    }

'''+s[b:]
io.open(p,'w',encoding='utf-8',newline='').write(s)

# ---- service
R='app/Services/ReportService.php'
s=load(R); nl='\r\n' if '\r\n' in s else '\n'; s=s.replace('\r\n','\n')
a=s.index('    /**\n     * The earlier report that already holds most of these rows')
b=s.index('    public static function import(')
s=s[:a]+r'''    /**
     * The rows of an upload that may be stored for this aggregator and month (YYYY-MM).
     * A month that already has a report needs a decision: 'append' keeps only the rows not stored yet,
     * 'replace' removes the old report, which is allowed only while none of it has been paid out.
     */
    public static function resolvePeriod(array $content, string $source, string $period, ?string $existing = null): array
    {
        $found = array_unique(array_map(fn ($r) => substr($r['reporting_month'], 0, 7), $content));
        if (array_values($found) !== [$period]) {
            throw new \Exception(__('The file holds reporting month :found, not :chosen. Check the file or the period.', ['found' => implode(', ', $found), 'chosen' => $period]));
        }

        $month = $period.'-01';
        $old = ReportImport::where('source', $source)
            ->whereHas('rows', fn ($q) => $q->where('reporting_month', $month))->get();
        if ($old->isEmpty()) {
            return $content;
        }

        if ($existing === 'replace') {
            foreach ($old as $report) {
                if ($report->rows()->where('generated', true)->where('status', 'finalized')->exists()) {
                    throw new \Exception(__(':file is already in a transaction, so it cannot be replaced. Upload as a follow-up report instead.', ['file' => $report->original_filename]));
                }
                if ($report->rows()->where('reporting_month', '!=', $month)->exists()) {
                    throw new \Exception(__(':file also holds other months. Delete it by hand before replacing.', ['file' => $report->original_filename]));
                }
            }
            $old->each->delete();

            return $content;
        }

        if ($existing !== 'append') {
            $list = $old->map(fn ($r) => $r->original_filename.' ('.$r->created_at?->format('d-m-Y').', '.number_format($r->total_rows, 0, ',', '.').' '.__('rows').')')->implode('; ');

            throw new \Exception(__('This aggregator already has a report for :period: :list. Choose "Follow-up report" or "Replace old report" and upload again.', ['period' => $period, 'list' => $list]));
        }

        $key = fn (array $r) => implode('|', [$r['isrc'], $r['platform'], $r['region'], substr($r['sales_month'], 0, 10),
            (int) $r['quantity'], number_format((float) $r['net_revenue'], 6, '.', ''), $r['sales_type'] ?? '']);

        // Counted, not just listed: a file may legitimately hold the same line more than once.
        $stored = [];
        $rows = DB::table('report_rows')->whereIn('report_import_id', $old->pluck('id'))->where('reporting_month', $month)
            ->select('isrc', 'platform', 'region', 'sales_month', 'quantity', 'net_revenue', 'sales_type');
        foreach ($rows->cursor() as $row) {
            $k = $key((array) $row);
            $stored[$k] = ($stored[$k] ?? 0) + 1;
        }

        $new = [];
        foreach ($content as $row) {
            $k = $key($row);
            if (($stored[$k] ?? 0) > 0) {
                $stored[$k]--;
            } else {
                $new[] = $row;
            }
        }
        if (! $new) {
            throw new \Exception(__('Every row in this file is already uploaded. Nothing was added.'));
        }

        return $new;
    }

'''+s[b:]
s=s.replace("public static function import($file, $source, $sheetname = null, bool $allowRepeat = false)","public static function import($file, $source, $sheetname, string $period, ?string $existing = null)")
s=s.replace("DB::transaction(function () use ($file, $source, $sheetname, $allowRepeat) {","DB::transaction(function () use ($file, $source, $sheetname, $period, $existing) {")
a=s.index('            if (! $allowRepeat')
b=s.index('            // Create report import\n',a)
s=s[:a]+"            $content = SELF::resolvePeriod($content, $source, $period, $existing);\n\n"+s[b:]
# a replaced report must also leave the totals
s=s.replace("""        });

        return true;
    }

    /**
     * Get track from ISRC""","""        });

        if ($existing === 'replace') {
            ProcessAggregate::dispatch();
        }

        return true;
    }

    /**
     * Get track from ISRC""")
assert 'ProcessAggregate::dispatch();\n        }\n\n        return true;' in s
io.open(R,'w',encoding='utf-8',newline='').write(s.replace('\n',nl))

C='app/Http/Controllers/Admin/Aggregator/ReportingController.php'
edit(C,"ReportService::import($file, $source, $sheet, $request->boolean('allow_repeat'));","""$period = sprintf('%04d-%02d', $request->integer('year'), $request->integer('month'));

            ReportService::import($file, $source, $sheet, $period, $request->input('existing'));""")
edit(C,"""        // Rows whose ISRC did not match any track""","""        // Which aggregator has delivered which month, newest first.
        $periods = DB::table('report_rows')->join('report_imports', 'report_imports.id', '=', 'report_rows.report_import_id')
            ->selectRaw('reporting_month, source, COUNT(DISTINCT report_import_id) as files, COUNT(*) as total_rows')
            ->groupBy('reporting_month', 'source')->orderByDesc('reporting_month')->get()
            ->groupBy('reporting_month')->take(12);

        // Rows whose ISRC did not match any track""")
edit(C,"'batches', 'reportingSummary', 'orphans'","'batches', 'reportingSummary', 'orphans', 'periods'")

edit('app/Http/Requests/Admin/UploadReportRequest.php',"""            'sheet'     => 'nullable|string|max:100',""","""            'sheet'     => 'nullable|string|max:100',
            'source'    => 'required|in:believe,soundon,lokamusik',
            'month'     => 'required|integer|between:1,12',
            'year'      => 'required|integer|between:2000,2100',
            'existing'  => 'nullable|in:append,replace',""")

V='resources/views/admin/aggregator/reporting/index.blade.php'
s=load(V); nl='\r\n' if '\r\n' in s else '\n'; s=s.replace('\r\n','\n')
a=s.index('                        <div class="form-check form-switch">\n                            <input class="form-check-input" type="checkbox" role="switch" id="allow_repeat"')
b=s.index('                        </div>\n',a)+len('                        </div>\n')
s=s[:a]+"""                        <div class="row g-2 mb-3">
                            <div class="col-7">
                                <label for="report-month" class="form-label">{{ __('Reporting Month') }}</label>
                                <select name="month" id="report-month" class="form-select" required>
                                    <option value="">{{ __('Choose month') }}</option>
                                    @for ($m = 1; $m <= 12; $m++)
                                        <option value="{{ $m }}" @selected(old('month') == $m)>{{ \\Carbon\\Carbon::create(2000, $m, 1)->translatedFormat('F') }}</option>
                                    @endfor
                                </select>
                            </div>
                            <div class="col-5">
                                <label for="report-year" class="form-label">{{ __('Reporting Year') }}</label>
                                <input type="number" name="year" id="report-year" class="form-control" min="2000" max="2100" value="{{ old('year', now()->year) }}" required>
                            </div>
                        </div>
                        <div class="mb-0">
                            <label for="report-existing" class="form-label">{{ __('If this month already has a report') }}</label>
                            <select name="existing" id="report-existing" class="form-select">
                                <option value="">{{ __('Stop and tell me') }}</option>
                                <option value="append">{{ __('Follow-up report: add only new rows') }}</option>
                                <option value="replace">{{ __('Replace old report (only if not yet in a transaction)') }}</option>
                            </select>
                            <div class="form-text">{{ __('If the aggregator corrected figures, choose Replace; a follow-up would count them twice.') }}</div>
                        </div>
"""+s[b:]
def once(old,new):
    global s
    assert s.count(old)==1,(old,s.count(old)); s=s.replace(old,new)
once("""<button type="button" role="tab" data-bs-toggle="tab" data-bs-target="#orphans">""","""<button type="button" role="tab" data-bs-toggle="tab" data-bs-target="#periods">{{ __('Per Month') }}</button>
        <button type="button" role="tab" data-bs-toggle="tab" data-bs-target="#orphans">""")
once("""        <div class="tab-pane fade" id="orphans" role="tabpanel">""","""        <div class="tab-pane fade" id="periods" role="tabpanel">
            <section class="kt-wrap">
                <div class="table-responsive">
                    <table class="table w-100">
                        <thead><tr>
                            <th>{{ __('Reporting Month') }}</th>
                            <th>{{ __('Believe') }}</th>
                            <th>{{ __('SoundOn') }}</th>
                            <th>{{ __('Lokamusik') }}</th>
                        </tr></thead>
                        <tbody>
                            @foreach ($periods as $month => $rows)
                                <tr>
                                    <td>{{ \\Carbon\\Carbon::parse($month)->translatedFormat('F Y') }}</td>
                                    @foreach (['believe', 'soundon', 'lokamusik'] as $name)
                                        @php($cell = $rows->firstWhere('source', $name))
                                        <td>
                                            @if ($cell)
                                                {{ number_format($cell->total_rows, 0, ',', '.') }} {{ __('rows') }}
                                                @if ($cell->files > 1)<span class="badge bg-warning text-dark">{{ $cell->files }} file</span>@endif
                                            @else
                                                <span class="text-muted">{{ __('Not uploaded') }}</span>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
        <div class="tab-pane fade" id="orphans" role="tabpanel">""")
io.open(V,'w',encoding='utf-8',newline='').write(s.replace('\n',nl))

p='resources/lang/id.json'
s=load(p); nl='\r\n' if '\r\n' in s else '\n'
s=re.sub(r',\r?\n\s*"(Upload anyway, even if the same rows were uploaded before|This report looks already uploaded[^\n]*?)": "[^\n]*"(?=,?\r?\n)','',s)
have=json.loads(s); body=s.rstrip()[:-1].rstrip()
for k,v in {"The file holds reporting month :found, not :chosen. Check the file or the period.":"Isi file untuk bulan laporan :found, bukan :chosen. Periksa file atau pilihan periodenya.",
":file is already in a transaction, so it cannot be replaced. Upload as a follow-up report instead.":":file sudah masuk transaksi, jadi tidak bisa diganti. Unggah sebagai laporan susulan.",
":file also holds other months. Delete it by hand before replacing.":":file juga berisi bulan lain. Hapus secara manual sebelum mengganti.",
"This aggregator already has a report for :period: :list. Choose \"Follow-up report\" or \"Replace old report\" and upload again.":"Aggregator ini sudah punya laporan untuk :period: :list. Pilih \"Laporan susulan\" atau \"Ganti laporan lama\", lalu unggah lagi.",
"Every row in this file is already uploaded. Nothing was added.":"Semua baris di file ini sudah pernah diunggah. Tidak ada yang ditambahkan.",
"rows":"baris","Reporting Month":"Bulan Laporan","Reporting Year":"Tahun Laporan","Choose month":"Pilih bulan","If this month already has a report":"Jika bulan ini sudah punya laporan",
"Stop and tell me":"Hentikan dan beri tahu saya","Follow-up report: add only new rows":"Laporan susulan: tambahkan baris baru saja",
"Replace old report (only if not yet in a transaction)":"Ganti laporan lama (hanya jika belum masuk transaksi)",
"If the aggregator corrected figures, choose Replace; a follow-up would count them twice.":"Kalau aggregator memperbaiki angka, pilih Ganti; laporan susulan akan menghitungnya dua kali.",
"Per Month":"Per Bulan","Not uploaded":"Belum diunggah"}.items():
    if k not in have: body+=','+nl+'    '+json.dumps(k)+': '+json.dumps(v,ensure_ascii=False)
out=body+nl+'}'+nl; json.loads(out); io.open(p,'w',encoding='utf-8',newline='').write(out)
