import io, json

def load(p):
    return io.open(p, encoding='utf-8', newline='').read()

def edit(p, old, new, n=1):
    s = load(p)
    nl = '\r\n' if '\r\n' in s else '\n'
    s = s.replace('\r\n', '\n')
    assert s.count(old) == n, (p, old[:70], s.count(old))
    io.open(p, 'w', encoding='utf-8', newline='').write(s.replace(old, new).replace('\n', nl))

# the three starting aggregators are data, not code
M = 'database/migrations/2026_12_14_100000_report_currency_source_and_share_history.php'
edit(M, """            $table->string('currency', 3)->nullable()->after('source');
        });
""", """            $table->string('currency', 3)->nullable()->after('source');
        });

        // The starting list; from here on it is managed in Settings > Aggregators.
        DB::table('app_settings')->insertOrIgnore([
            'key' => 'aggregators',
            'value' => json_encode(['believe' => ['name' => 'Believe'], 'soundon' => ['name' => 'SoundOn'], 'lokamusik' => ['name' => 'Lokamusik']]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
""")
edit(M, "use Illuminate\\Database\\Schema\\Blueprint;\n", "use Illuminate\\Database\\Schema\\Blueprint;\nuse Illuminate\\Support\\Facades\\DB;\n")

edit('routes/web/admin.php', """            Route::delete('aggregators/{slug}',""", """            Route::put('aggregators/{slug}', [\\App\\Http\\Controllers\\Admin\\AggregatorSettingsController::class, 'rename'])->name('admin.settings.aggregators.rename');
            Route::delete('aggregators/{slug}',""")

edit('app/Services/ReportService.php', "\\App\\Support\\Aggregators::custom()[$source] ?? null", "\\App\\Support\\Aggregators::list()[$source] ?? null")
edit('app/Services/ReportService.php', "$sheetname, $custom['columns']);", "$sheetname, $custom['columns'] ?? throw new \\Exception(\"Invalid source\"));")

V = 'resources/views/admin/aggregator/reporting/index.blade.php'
edit(V, "@foreach (\\App\\Support\\Aggregators::custom() as $slug => $aggregator)", "@foreach (array_filter(\\App\\Support\\Aggregators::list(), fn ($a) => isset($a['columns'])) as $slug => $aggregator)")
# show the column list of whichever aggregator is selected first, not always Believe's
edit(V, """            $('#source').change(function (e) {""", """            setTimeout(() => $('#source').trigger('change'));
            $('#source').change(function (e) {""")

V = 'resources/views/admin/settings/aggregators.blade.php'
s = load(V).replace('\r\n', '\n')
s = s.replace("$sample = session('aggregator_sample') ?? (old('headers') ? ['name' => old('name'), 'headers' => json_decode(old('headers'), true)] : null);",
              "$sample = session('aggregator_sample') ?? (old('headers') ? ['slug' => old('slug'), 'name' => old('name'), 'headers' => json_decode(old('headers'), true)] : null);\n    $current = $sample && $sample['slug'] ? (\\App\\Support\\Aggregators::list()[$sample['slug']]['columns'] ?? []) : [];")
a = s.index('        <ul class="list-group mb-3">')
b = s.index('        </ul>\n', a) + len('        </ul>\n')
s = s[:a] + """        <ul class="list-group mb-3">
            @foreach (\\App\\Support\\Aggregators::list() as $slug => $aggregator)
                <li class="list-group-item">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <form method="POST" action="{{ route('admin.settings.aggregators.rename', $slug) }}" class="d-flex gap-2 m-0 flex-grow-1">
                            @csrf @method('PUT')
                            <input type="text" name="name" value="{{ $aggregator['name'] }}" maxlength="40" required class="form-control" aria-label="{{ __('Aggregator name') }}">
                            <button class="an-btn" type="submit">{{ __('Save name') }}</button>
                        </form>
                        <form method="POST" action="{{ route('admin.settings.aggregators.destroy', $slug) }}" class="m-0"
                              onsubmit="return confirm(@js(__('Remove this aggregator?')))">
                            @csrf @method('DELETE')
                            <button class="an-btn" type="submit">{{ __('Delete') }}</button>
                        </form>
                    </div>
                    @if (isset($aggregator['columns']))
                        <details class="mt-2">
                            <summary class="small">{{ __('Change report columns') }}</summary>
                            <form method="POST" action="{{ route('admin.settings.aggregators.sample') }}" enctype="multipart/form-data" class="d-flex flex-wrap gap-2 mt-2">
                                @csrf
                                <input type="hidden" name="slug" value="{{ $slug }}">
                                <input type="file" name="sample" accept=".xlsx,.xls" required class="form-control w-auto" aria-label="{{ __('Sample Excel report') }}">
                                <button class="an-btn" type="submit">{{ __('Read columns') }}</button>
                            </form>
                        </details>
                    @endif
                </li>
            @endforeach
        </ul>
""" + s[b:]

def once(old, new):
    global s
    assert s.count(old) == 1, (old[:60], s.count(old))
    s = s.replace(old, new)

once("""                <input type="hidden" name="name" value="{{ $sample['name'] }}">""", """                <input type="hidden" name="slug" value="{{ $sample['slug'] }}">
                <input type="hidden" name="name" value="{{ $sample['name'] }}">""")
once('$guess = old("columns.$field") ?? collect(', '$guess = old("columns.$field") ?? $current[$field] ?? collect(')
once("<h2>{{ __('Aggregators') }}</h2>", "<h2>{{ __('Aggregators') }}</h2>")
io.open(V, 'w', encoding='utf-8', newline='').write(s)

p = 'resources/lang/id.json'
s = load(p)
nl = '\r\n' if '\r\n' in s else '\n'
have = json.loads(s)
body = s.rstrip()[:-1].rstrip()
for k, v in {
    "Aggregator saved.": "Aggregator disimpan.", "Save name": "Simpan nama", "Change report columns": "Ubah kolom laporan",
    "Reports or releases use this aggregator, so it cannot be removed.": "Aggregator ini dipakai laporan atau rilisan, jadi tidak bisa dihapus.",
}.items():
    if k not in have:
        body += ',' + nl + '    ' + json.dumps(k) + ': ' + json.dumps(v, ensure_ascii=False)
out = body + nl + '}' + nl
json.loads(out)
io.open(p, 'w', encoding='utf-8', newline='').write(out)

t = 'tests/Feature/FollowUpSettlementTest.php'
s = load(t).rstrip()
assert s.endswith('}')
s = s[:-1] + r'''
    public function test_aggregators_are_renamed_and_removed_in_settings(): void
    {
        $admin = $this->staff(['manage-settings']);
        $this->assertSame(['Believe', 'SoundOn', 'Lokamusik'], array_values(\App\Support\Aggregators::all()));

        $release = DB::table('releases')->insertGetId($this->releaseRow(['aggregator' => 'SoundOn']));
        $this->actingAs($admin)->put(route('admin.settings.aggregators.rename', 'soundon'), ['name' => 'SoundOn ID']);
        $this->assertSame('SoundOn ID', \App\Support\Aggregators::all()['soundon']);
        $this->assertSame('SoundOn ID', DB::table('releases')->where('id', $release)->value('aggregator'));

        $this->actingAs($admin)->put(route('admin.settings.aggregators.rename', 'soundon'), ['name' => 'believe'])->assertSessionHasErrors();
        $this->actingAs($admin)->delete(route('admin.settings.aggregators.destroy', 'soundon'))->assertSessionHasErrors();
        $this->actingAs($admin)->delete(route('admin.settings.aggregators.destroy', 'believe'))->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey('believe', \App\Support\Aggregators::all());
        $this->actingAs($admin)->get(route('admin.settings.index'))->assertOk()->assertSee('SoundOn ID');
    }

    /** A releases row with every column the table insists on. */
    private function releaseRow(array $values): array
    {
        $required = DB::select("select column_name as c, data_type as t from information_schema.columns where table_schema = database() and table_name = 'releases' and is_nullable = 'NO' and column_default is null and extra not like '%auto_increment%'");
        foreach ($required as $column) {
            $values += [$column->c => match (true) {
                str_contains($column->t, 'int') || $column->t === 'decimal' => 1,
                str_contains($column->t, 'date') || $column->t === 'timestamp' => now(),
                default => 'x',
            }];
        }

        return $values;
    }
}
'''
s = s.replace("$excel = $read('validateExcelFileLokamusik'", "$excel = $read('validateExcelFileLokamusik'")
io.open(t, 'w', encoding='utf-8', newline='').write(s)
print('ok')
