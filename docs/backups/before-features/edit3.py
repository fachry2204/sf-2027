import io, json, re

def load(p):
    return io.open(p, encoding='utf-8', newline='').read()

def save(p, s, nl):
    io.open(p, 'w', encoding='utf-8', newline='').write(s.replace('\n', nl))

def read(p):
    s = load(p)
    nl = '\r\n' if '\r\n' in s else '\n'
    return s.replace('\r\n', '\n'), nl

def edit(p, old, new, n=1):
    s, nl = read(p)
    assert s.count(old) == n, (p, old[:70], s.count(old))
    save(p, s.replace(old, new), nl)

edit('routes/web/admin.php', """            Route::post('wa/webhook', [SettingsController::class, 'webhook'])->name('admin.settings.webhook');
""", """            Route::post('wa/webhook', [SettingsController::class, 'webhook'])->name('admin.settings.webhook');
            Route::post('aggregators/sample', [\\App\\Http\\Controllers\\Admin\\AggregatorSettingsController::class, 'sample'])->name('admin.settings.aggregators.sample');
            Route::post('aggregators/add', [\\App\\Http\\Controllers\\Admin\\AggregatorSettingsController::class, 'store'])->name('admin.settings.aggregators.store');
            Route::delete('aggregators/{slug}', [\\App\\Http\\Controllers\\Admin\\AggregatorSettingsController::class, 'destroy'])->name('admin.settings.aggregators.destroy');
""")

V = 'resources/views/admin/settings/index.blade.php'
edit(V, """data-tab="{{ $key }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}">{{ $title }}</button>
        @endforeach
""", """data-tab="{{ $key }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}">{{ $title }}</button>
        @endforeach
        <button type="button" role="tab" data-tab="aggregators" aria-selected="false">{{ __('Aggregators') }}</button>
""")
edit(V, """        </section>
    @endforeach
</div>
@endsection""", """        </section>
    @endforeach
    @include('admin.settings.aggregators')
</div>
@endsection""")

edit('app/Http/Requests/Admin/UploadReportRequest.php', """            'source'    => 'required|in:believe,soundon,lokamusik',""",
     """            'source'    => ['required', \\Illuminate\\Validation\\Rule::in(array_keys(\\App\\Support\\Aggregators::all()))],""")

for p in ['app/Http/Requests/Admin/ReviewReleaseRequest.php', 'app/V2/Domains/Aggregator/Requests/ReviewReleaseRequest.php']:
    s, nl = read(p)
    m = re.search(r"'aggregator'\s*=>\s*'([^']*)\|in:Believe,SoundOn,Lokamusik'", s)
    assert m, p
    rules = ', '.join("'%s'" % r for r in m.group(1).split('|'))
    s = s[:m.start()] + "'aggregator' => [%s, \\Illuminate\\Validation\\Rule::in(array_values(\\App\\Support\\Aggregators::all()))]" % rules + s[m.end():]
    save(p, s, nl)

edit('app/V2/Domains/Aggregator/Services/ReleaseFormService.php', "? ['Believe', 'SoundOn', 'Lokamusik']", "? array_values(\\App\\Support\\Aggregators::all())")
edit('resources/views/admin/aggregator/create.blade.php', "@foreach (['Believe', 'SoundOn', 'Lokamusik'] as $name)", "@foreach (\\App\\Support\\Aggregators::all() as $name)")

for p in ['resources/views/admin/aggregator/show.blade.php', 'resources/views/admin/aggregator/show-v2.blade.php']:
    s, nl = read(p)
    lines = s.split('\n')
    hits = [i for i, l in enumerate(lines) if re.search(r'<option value="(Believe|SoundOn|Lokamusik)"', l)]
    assert len(hits) == 3 and hits[2] - hits[0] == 2, (p, hits)
    ind = lines[hits[0]][:len(lines[hits[0]]) - len(lines[hits[0]].lstrip())]
    lines[hits[0]:hits[2] + 1] = [ind + '@foreach (\\App\\Support\\Aggregators::all() as $name)',
                                  ind + '    <option value="{{ $name }}" @selected($release->aggregator == $name)>{{ $name }}</option>',
                                  ind + '@endforeach']
    save(p, '\n'.join(lines), nl)

V = 'resources/views/admin/aggregator/reporting/index.blade.php'
edit(V, """                                <option value="believe">{{ __('Believe') }}</option>
                                <option value="soundon">{{ __('SoundOn') }}</option>
                                <option value="lokamusik">{{ __('Lokamusik') }}</option>
""", """                                @foreach (\\App\\Support\\Aggregators::all() as $slug => $name)
                                    <option value="{{ $slug }}" @selected(old('source') === $slug)>{{ $name }}</option>
                                @endforeach
""")
edit(V, """                        <div id="alert-lokamusik" class="source-alert alert alert-warning fade d-none">""", """                        @foreach (\\App\\Support\\Aggregators::custom() as $slug => $aggregator)
                            <div id="alert-{{ $slug }}" class="source-alert alert alert-warning fade d-none">
                                {{ __('Report must be in Excel format and has the following columns:') }} {{ implode(', ', $aggregator['columns']) }}
                            </div>
                        @endforeach
                        <div id="alert-lokamusik" class="source-alert alert alert-warning fade d-none">""")
edit(V, """                            <th>{{ __('Believe') }}</th>
                            <th>{{ __('SoundOn') }}</th>
                            <th>{{ __('Lokamusik') }}</th>""", """                            @foreach (\\App\\Support\\Aggregators::all() as $name)
                                <th>{{ $name }}</th>
                            @endforeach""")
edit(V, "@foreach (['believe', 'soundon', 'lokamusik'] as $name)", "@foreach (array_keys(\\App\\Support\\Aggregators::all()) as $name)")

# added aggregators are read like Lokamusik, with their own column names
R = 'app/Services/ReportService.php'
edit(R, """                $excel = SELF::validateExcelFileLokamusik($file, $sheetname);
            }
            else {""", """                $excel = SELF::validateExcelFileLokamusik($file, $sheetname);
            }
            else if ($custom = \\App\\Support\\Aggregators::custom()[$source] ?? null) {
                $excel = SELF::validateExcelFileLokamusik($file, $sheetname, $custom['columns']);
            }
            else {""")
edit(R, """            else if ($source == 'lokamusik') {
                $content = SELF::getExcelFileDataLokamusik($sheet, $highestRow, $highestColumn, $map);
            }
            else {
                throw new \\Exception("Invalid source");
            }""", """            else {
                $content = SELF::getExcelFileDataLokamusik($sheet, $highestRow, $highestColumn, $map);
            }""")
edit(R, """    private static function validateExcelFileLokamusik($file, $sheetname = null)""",
     """    /** $columns (field => column name) replaces Lokamusik's names for an aggregator added in Settings. */
    private static function validateExcelFileLokamusik($file, $sheetname = null, ?array $columns = null)""")

s, nl = read(R)
a = s.index('    /** $columns (field => column name)')
head, tail = s[:a], s[a:]

def sub(old, new):
    global tail
    assert tail.count(old) == 1, (old[:70], tail.count(old))
    tail = tail.replace(old, new)

sub("""        for ($col = 'A'; $col <= $highestColumn; ++$col) {
            $cell   = $sheet->getCell($col . '1');
            $value  = $cell->getFormattedValue();

            if(is_null($value)) {
                continue;
            }
""", """        if ($columns) {
            $map_row = array_flip($columns);
        }

        // rangeToArray also reaches the columns after Z
        foreach ($sheet->rangeToArray('A1:' . $highestColumn . '1', null, false, true, true)[1] as $col => $value) {
            $value = trim((string) $value);
""")
sub("""        $mustPresent = ['reporting_month','sales_month','platform','region','artist_name','track_title','upc','isrc','quantity','net_revenue','sales_type'];""",
    """        $mustPresent = $columns
            ? array_keys(array_filter(\\App\\Support\\Aggregators::FIELDS))
            : ['reporting_month','sales_month','platform','region','artist_name','track_title','upc','isrc','quantity','net_revenue','sales_type'];""")
sub("""            for ($col = 'A'; $col <= $highestColumn; ++$col) {

                // Skip if column not mapped
                if(!isset($map[$col])) {
                    continue;
                }
""", """            foreach (array_keys($map) as $col) {
""")
old = """                        else if (preg_match('/^\\d{4}-\\d{2}-\\d{2}~\\d{4}-\\d{2}-\\d{2}$/', $value)) {"""
sub(old, """                        else if (preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $value)) {
                            $value = Carbon::createFromFormat('Y-m-d', $value)->format('Y-m-1');
                        }
""" + old)
sub("""['platform','region','label_name','artist_name','release_title','track_title','upc','isrc'])""",
    """['platform','region','label_name','artist_name','release_title','track_title','upc','isrc','sales_type','currency_code'])""")
sub("""            $rowData['release_title'] = '';
""", """            $rowData += ['release_title' => '', 'label_name' => ''];
""")
save(R, head + tail, nl)

p = 'resources/lang/id.json'
s = load(p)
nl = '\r\n' if '\r\n' in s else '\n'
have = json.loads(s)
body = s.rstrip()[:-1].rstrip()
for k, v in {
    "New share applies from reporting month": "Share baru berlaku mulai bulan laporan", "before that": "sebelumnya",
    "The file is in :found, not :chosen.": "File memakai mata uang :found, bukan :chosen.", "Currency": "Mata Uang",
    "Choose currency": "Pilih mata uang", "Rupiah reports need no exchange rate.": "Laporan Rupiah tidak perlu kurs.",
    ":currency to IDR": ":currency ke IDR", "No exchange rate needed": "Tidak perlu kurs",
    ":count rows matched to an account.": ":count baris cocok dengan akun.", "UPC registered": "UPC terdaftar", "Yes": "Ya", "No": "Tidak",
    ":count UPC/ISRC in this report have no account.": ":count UPC/ISRC di laporan ini belum punya akun.",
    ":count of them have a registered UPC: check the ISRC.": ":count di antaranya UPC-nya terdaftar: periksa ISRC-nya.",
    "Download list (Excel)": "Unduh daftar (Excel)", "Check UPC/ISRC again": "Cek ulang UPC/ISRC", "Aggregators": "Aggregator",
    "Used when uploading reports and when choosing where a release is distributed.": "Dipakai saat mengunggah laporan dan saat memilih tujuan distribusi rilis.",
    "Built in": "Bawaan", "Remove this aggregator?": "Hapus aggregator ini?", "Delete": "Hapus",
    "Match each field with a column in the sample of :name.": "Cocokkan tiap data dengan kolom di contoh file :name.",
    "Sales type": "Jenis penjualan", "Choose a column": "Pilih kolom", "Not in the file": "Tidak ada di file", "Save aggregator": "Simpan aggregator",
    "Aggregator name": "Nama aggregator", "Sample Excel report": "Contoh laporan Excel",
    "Only the first row is read, to list the column names. The file is not kept.": "Hanya baris pertama yang dibaca untuk daftar nama kolom. File tidak disimpan.",
    "Read columns": "Baca kolom", "An aggregator with this name already exists.": "Aggregator dengan nama ini sudah ada.",
    "The first row of the sample has no column names.": "Baris pertama contoh file tidak berisi nama kolom.", "Aggregator added.": "Aggregator ditambahkan.",
    "Aggregator removed.": "Aggregator dihapus.", "Reports of this aggregator are stored, so it cannot be removed.": "Sudah ada laporan dari aggregator ini, jadi tidak bisa dihapus.",
}.items():
    if k not in have:
        body += ',' + nl + '    ' + json.dumps(k) + ': ' + json.dumps(v, ensure_ascii=False)
out = body + nl + '}' + nl
json.loads(out)
io.open(p, 'w', encoding='utf-8', newline='').write(out)

# tests
t = 'tests/Feature/FollowUpSettlementTest.php'
s = load(t).rstrip()
assert s.endswith('}')
s = s[:-1] + load('docs/backups/before-features/tests.part')
io.open(t, 'w', encoding='utf-8', newline='').write(s)
print('ok')
