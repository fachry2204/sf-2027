import io,json
def edit(p,old,new,n=1):
    s=io.open(p,encoding='utf-8',newline='').read(); nl='\r\n' if '\r\n' in s else '\n'; s=s.replace('\r\n','\n')
    assert s.count(old)==n,(p,old[:60],s.count(old)); io.open(p,'w',encoding='utf-8',newline='').write(s.replace(old,new).replace('\n',nl))

S='app/Services/SettlementService.php'
edit(S,"""                ->where('generated', false)
                ->get();
""","""                ->where('generated', false)
                ->get();

            // Transactions this quarter already has: late rows are added to the unpaid one,
            // or become a follow-up when the money is already on its way.
            $existing = Settlement::with('slip')->where('profileid', $profile->id)->where('type', 'aggregator')
                ->where('year', $year)->where('quarter', $quarter)->where('status', '!=', 'cancelled')
                ->orderByDesc('id')->get();
            $open = $existing->filter(fn ($s) => $s->isOpen())->sortByDesc(fn ($s) => $s->status === 'pending')->first();
            $suffix = $existing->isNotEmpty() ? Settlement::FOLLOW_UP : '';
""")
edit(S,"""            $newItems = $months->map(function ($monthKey) use ($groupedData, $profile) {""","""            $newItems = $months->map(function ($monthKey) use ($groupedData, $profile, $suffix) {""")
edit(S,"""                    'description'       => 'Royalty ' . date('F Y', strtotime($monthKey . '-01')),""","""                    'description'       => 'Royalty ' . date('F Y', strtotime($monthKey . '-01')) . $suffix,""")
edit(S,"""            $items = $oldItems->merge($newItems);
          ""","""            // A follow-up lists only the months that actually received something.
            if ($existing->isNotEmpty()) {
                $newItems = $newItems->filter(fn ($item) => $item['report_row_ids']->isNotEmpty())->values();
            }

            $items = $oldItems->merge($newItems);
          """)
edit(S,"""            // Skip if unpaid revenue is zero
            if(!$allow_empty && round($subtotal, 0) == 0) {""","""            // Skip if unpaid revenue is zero. A quarter that has a transaction never gets an empty second one.
            if((!$allow_empty || $existing->isNotEmpty()) && round($subtotal, 0) == 0) {""")
edit(S,"""            // Calculate tax
            $taxrate    = $profile->is_company ? -2.000 : -2.500;
            $taxrate2   = 0.000;
""","""            // Calculate tax
            $taxrate    = $open ? (float) $open->taxrate : ($profile->is_company ? -2.000 : -2.500);
            $taxrate2   = $open ? (float) $open->taxrate2 : 0.000;
""")
edit(S,"""            // Build settlement
            $settlements[] = [""","""            // What the open transaction will amount to once these items join it.
            $mergedTotal = null;
            $status = $total < $minimum ? 'carried_over' : 'pending';
            if ($open) {
                $combined = $open->subtotal + $subtotal;
                $mergedTotal = $combined + $combined * ($taxrate + $taxrate2) / 100;
                $status = $open->status === 'pending' || $mergedTotal >= $minimum ? 'pending' : 'carried_over';
            }

            // Build settlement
            $settlements[] = [
                'existing_id'           => $open?->id,
                'follow_up'             => ! $open && $existing->isNotEmpty(),
                'merged_total'          => $mergedTotal,""")
edit(S,"""                'status'                => $total < $minimum ? 'carried_over' : 'pending',
                'skip_carryover_check'  => $total < $minimum ? false : true,""","""                'status'                => $status,
                'skip_carryover_check'  => $status !== 'carried_over',""")
edit(S,"""            $rowIds = [];
            foreach($settlements as $settlement) {

                // Create settlement
                $stl = Settlement::create($settlement);
""","""            // A preview that is out of date must never pay the same rows again.
            $ids = collect($settlements)->flatMap(fn ($s) => collect($s['items'])->flatMap(fn ($i) => collect($i['report_row_ids'] ?? [])));
            foreach ($ids->chunk(1000) as $chunk) {
                if (ReportRow::whereIn('id', $chunk->all())->where('generated', true)->lockForUpdate()->exists()) {
                    throw new \\RuntimeException(__('These transactions were already created. Generate them again.'));
                }
            }

            $rowIds = [];
            foreach($settlements as $settlement) {

                if ($settlement['existing_id'] ?? null) {
                    $stl = Settlement::with('slip')->lockForUpdate()->find($settlement['existing_id']);
                    if (! $stl || ! $stl->isOpen()) {
                        throw new \\RuntimeException(__('A transaction changed while you were reviewing. Generate them again.'));
                    }

                    $subtotal = $stl->subtotal + $settlement['subtotal'];
                    $tax = $subtotal * $stl->taxrate / 100;
                    $tax2 = $subtotal * $stl->taxrate2 / 100;
                    $stl->update([
                        'gross'                 => $stl->gross + $settlement['gross'],
                        'aggregator'            => $stl->aggregator + $settlement['aggregator'],
                        'subtotal'              => $subtotal,
                        'tax'                   => $tax,
                        'tax2'                  => $tax2,
                        'total'                 => $subtotal + $tax + $tax2,
                        'status'                => $settlement['status'],
                        'skip_carryover_check'  => $settlement['skip_carryover_check'],
                    ]);
                }
                else {
                    // Create settlement
                    $stl = Settlement::create($settlement);
                }
""")

M='app/Models/Settlement/Settlement.php'
edit(M,"""    protected $table = 'settlements';
""","""    protected $table = 'settlements';

    /** Ends the description of items that arrived after their quarter was first generated. */
    public const FOLLOW_UP = ' (Susulan)';

    /** Can late revenue still be added? Not once it is paid, has a slip, or was merged into a later quarter. */
    public function isOpen(): bool
    {
        return ($this->status === 'pending' && ! $this->slip)
            || ($this->status === 'carried_over' && ! $this->skip_carryover_check);
    }

    /** Counts that tell a follow-up transaction (only late items) from a normal one. */
    public function scopeWithFollowUpCounts($query)
    {
        return $query->withCount([
            'items as late_items' => fn ($q) => $q->where('type', 'revenue')->where('description', 'like', '%'.self::FOLLOW_UP),
            'items as first_items' => fn ($q) => $q->where('type', 'revenue')->where('description', 'not like', '%'.self::FOLLOW_UP),
        ]);
    }

    public function getIsFollowUpAttribute(): bool
    {
        return $this->late_items > 0 && ! $this->first_items;
    }
""")

edit('resources/views/components/settlement.blade.php',"str_replace('Royalty ', '', $item->description)","str_replace(['Royalty ', \\App\\Models\\Settlement\\Settlement::FOLLOW_UP], '', $item->description)")

C='app/Http/Controllers/Admin/Aggregator/SettlementController.php'
edit(C,"""        $query = Settlement::with('profile');
        if($request->userid) {
            $query->where('profileid', $request->input('userid'));
        }
        if($request->year) {
            $query->where('year', $request->input('year'));
        }
        if($request->quarter) {
            $query->where('quarter', $request->input('quarter'));
        }
        if($request->status) {
            $query->where('status', $request->input('status'));
        }

        $duplicate_query""","""        $query = Settlement::with('profile')->withFollowUpCounts();
        if($request->userid) {
            $query->where('profileid', $request->input('userid'));
        }
        if($request->year) {
            $query->where('year', $request->input('year'));
        }
        if($request->quarter) {
            $query->where('quarter', $request->input('quarter'));
        }
        if($request->status) {
            $query->where('status', $request->input('status'));
        }

        $duplicate_query""")
edit(C,"""                    'quarter'       => $row->quarter,
""","""                    'quarter'       => $row->quarter,
                    'follow_up'     => $row->is_follow_up,
""")

P='resources/views/admin/aggregator/settlement/preview.blade.php'
edit(P,"""                <td>{{ $settlement['recipient']->fullname }}</td>""","""                <td>{{ $settlement['recipient']->fullname }}
                    @if ($settlement['existing_id'])
                        <div class="small text-info">{{ __('Added to transaction #:id, new total :total', ['id' => $settlement['existing_id'], 'total' => 'Rp'.number_format($settlement['merged_total'], 0, ',', '.')]) }}</div>
                    @elseif ($settlement['follow_up'])
                        <div class="small text-warning">{{ __('Follow-up: this quarter was already paid or closed') }}</div>
                    @endif
                </td>""")

R='app/Services/ReportService.php'
edit(R,"""    public static function import($file, $source, $sheetname = null)
    {
        DB::transaction(function () use ($file, $source, $sheetname) {""","""    /**
     * The earlier report that already holds most of these rows, if any: ['filename' => ..., 'rows' => n].
     * A follow-up report for the same month has different rows, so it passes.
     */
    public static function repeatOf(array $content, string $source): ?array
    {
        $key = fn (array $r) => implode('|', [$r['isrc'], $r['platform'], $r['region'], substr($r['reporting_month'], 0, 10),
            substr($r['sales_month'], 0, 10), (int) $r['quantity'], number_format((float) $r['net_revenue'], 6, '.', ''), $r['sales_type'] ?? '']);

        $wanted = [];
        foreach ($content as $row) {
            $wanted[$key($row)] = true;
        }

        $found = [];
        $rows = DB::table('report_rows')->join('report_imports', 'report_imports.id', '=', 'report_rows.report_import_id')
            ->where('report_imports.source', $source)
            ->whereIn('reporting_month', array_values(array_unique(array_column($content, 'reporting_month'))))
            ->select('report_import_id', 'isrc', 'platform', 'region', 'reporting_month', 'sales_month', 'quantity', 'net_revenue', 'sales_type', 'original_filename');
        foreach ($rows->cursor() as $row) {
            if (isset($wanted[$k = $key((array) $row)])) {
                $found[$row->original_filename][$k] = true;
            }
        }

        foreach ($found as $filename => $keys) {
            if (count($keys) > count($wanted) / 2) {
                return ['filename' => $filename, 'rows' => count($keys)];
            }
        }

        return null;
    }

    public static function import($file, $source, $sheetname = null, bool $allowRepeat = false)
    {
        DB::transaction(function () use ($file, $source, $sheetname, $allowRepeat) {""")
edit(R,"""            // Create report import
            $timestamp""","""            if (! $allowRepeat && ($repeat = SELF::repeatOf($content, $source))) {
                throw new \\Exception(__('This report looks already uploaded: :rows rows are the same as in :file. Tick "Upload anyway" if it is intended.', ['rows' => $repeat['rows'], 'file' => $repeat['filename']]));
            }

            // Create report import
            $timestamp""")
edit('app/Http/Controllers/Admin/Aggregator/ReportingController.php',"ReportService::import($file, $source, $sheet);","ReportService::import($file, $source, $sheet, $request->boolean('allow_repeat'));")
edit('resources/views/admin/aggregator/reporting/index.blade.php',"""                            <input type="text" class="form-control" id="sheet" name="sheet" placeholder="{{ __('Sheet1') }}">
                        </div>
""","""                            <input type="text" class="form-control" id="sheet" name="sheet" placeholder="{{ __('Sheet1') }}">
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="allow_repeat" name="allow_repeat" value="1">
                            <label class="form-check-label" for="allow_repeat">{{ __('Upload anyway, even if the same rows were uploaded before') }}</label>
                        </div>
""")
edit('resources/views/customer/settlement/index.blade.php',"""<span class="st-per">Q{{ $s->quarter }} {{ $s->year }}</span>""","""<span class="st-per">Q{{ $s->quarter }} {{ $s->year }}</span>@if ($s->is_follow_up) <span class="st-pill is-carry">{{ __('Susulan') }}</span>@endif""")

p='resources/lang/id.json'
s=io.open(p,encoding='utf-8',newline='').read(); nl='\r\n' if '\r\n' in s else '\n'; have=json.loads(s); body=s.rstrip()[:-1].rstrip()
for k,v in {"These transactions were already created. Generate them again.":"Transaksi ini sudah dibuat. Silakan generate ulang.",
 "A transaction changed while you were reviewing. Generate them again.":"Ada transaksi yang berubah saat Anda memeriksa. Silakan generate ulang.",
 "Added to transaction #:id, new total :total":"Digabung ke transaksi #:id, total baru :total",
 "Follow-up: this quarter was already paid or closed":"Susulan: periode ini sudah dibayar atau ditutup",
 "This report looks already uploaded: :rows rows are the same as in :file. Tick \"Upload anyway\" if it is intended.":"Laporan ini sepertinya sudah pernah diunggah: :rows baris sama dengan :file. Aktifkan \"Tetap unggah\" jika memang disengaja.",
 "Upload anyway, even if the same rows were uploaded before":"Tetap unggah, walaupun baris yang sama sudah pernah diunggah","Susulan":"Susulan"}.items():
    if k not in have: body+=','+nl+'    '+json.dumps(k)+': '+json.dumps(v,ensure_ascii=False)
out=body+nl+'}'+nl; json.loads(out); io.open(p,'w',encoding='utf-8',newline='').write(out)
