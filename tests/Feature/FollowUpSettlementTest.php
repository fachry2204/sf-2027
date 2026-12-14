<?php

namespace Tests\Feature;

use App\Models\Settlement\Settlement;
use App\Models\User\Profile;
use App\Models\User\User;
use App\Services\ReportService;
use App\Services\SettlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Reports that arrive after a quarter was already generated must not produce a second transaction. */
class FollowUpSettlementTest extends TestCase
{
    use RefreshDatabase;

    private Profile $profile;
    private int $import;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::factory()->create();
        $this->profile = new Profile(['firstname' => 'A', 'lastname' => 'B', 'phone' => '1', 'country' => 'ID', 'address1' => 'A', 'city' => 'C',
            'state' => 'S', 'zip' => '1', 'bankname' => 'B', 'bankbranch' => 'B', 'accountname' => 'A', 'accountnumber' => '1', 'status' => 'verified']);
        $this->profile->userid = $user->id;
        $this->profile->save();
        $this->import = DB::table('report_imports')->insertGetId(['userid' => $user->id, 'source' => 'lokamusik', 'original_filename' => 'juni.xlsx', 'status' => 'completed', 'total_rows' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function row(float $amount, string $isrc): void
    {
        DB::table('report_rows')->insert(['report_import_id' => $this->import, 'reporting_month' => '2026-06-01', 'sales_month' => '2026-06-01',
            'platform' => 'Spotify', 'region' => 'ID', 'label_name' => 'L', 'artist_name' => 'A', 'release_title' => 'R', 'track_title' => 'T', 'upc' => '1', 'isrc' => $isrc, 'quantity' => 1,
            'currency_code' => 'IDR', 'net_revenue' => $amount, 'rupiah' => $amount, 'rupiah_exact' => $amount, 'client_rupiah_exact' => $amount,
            'aggregator_rupiah_exact' => 0, 'profileid' => $this->profile->id, 'status' => 'finalized', 'generated' => false, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function generate(bool $allowEmpty = false)
    {
        $service = app(SettlementService::class);
        $result = $service->generateAggregatorSettlements(2026, 2, false, $allowEmpty, 0);
        if ($result->isNotEmpty()) {
            $service->finalizeAggregatorSettlements();
        }

        return $result;
    }

    public function test_late_rows_join_the_unpaid_transaction(): void
    {
        $this->row(100000, 'X1');
        $this->generate();
        $this->row(50000, 'X2');
        $this->generate();

        $this->assertSame(1, Settlement::count());
        $s = Settlement::first();
        $this->assertEquals(150000, $s->subtotal);
        $this->assertEquals(150000, $s->gross);
        $this->assertEquals(146250, $s->total); // 2.5% tax on the combined amount
        $this->assertEquals(150000, $s->items()->sum('amount'));
    }

    public function test_late_rows_after_payment_make_a_labelled_follow_up_with_only_the_difference(): void
    {
        $this->row(100000, 'X1');
        $this->generate();
        Settlement::query()->update(['status' => 'transferred']);
        $this->row(50000, 'X2');
        $this->generate();

        $this->assertSame(2, Settlement::count());
        $late = Settlement::latest('id')->first();
        $this->assertEquals(50000, $late->subtotal);
        $this->assertSame(['Royalty June 2026 (Susulan)'], $late->items()->pluck('description')->all());
    }

    public function test_nothing_new_creates_nothing_even_when_empty_transactions_are_allowed(): void
    {
        $this->row(100000, 'X1');
        $this->generate(true);

        $this->assertTrue($this->generate(true)->isEmpty());
        $this->assertSame(1, Settlement::count());
    }

    public function test_the_same_preview_cannot_pay_rows_twice(): void
    {
        $this->row(100000, 'X1');
        $service = app(SettlementService::class);
        $service->generateAggregatorSettlements(2026, 2);
        $stale = unserialize(serialize(session('generated_aggregator_settlements')));
        $service->finalizeAggregatorSettlements();
        session(['generated_aggregator_settlements' => $stale]);

        $this->expectException(\RuntimeException::class);
        $service->finalizeAggregatorSettlements();
    }

    private function line(float $amount, string $isrc, string $month = '2026-06-01'): array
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

        $this->withoutExceptionHandling()->actingAs($admin)->get(route('admin.releases.reporting.index'))->assertOk()
            ->assertSee('name="month"', false)->assertSee('name="existing"', false)->assertSee('id="periods"', false);
    }

    public function test_the_review_screen_and_list_say_what_is_late(): void
    {
        $role = \App\Models\Access\Role::create(['name' => 'R'.uniqid(), 'description' => 'Test']);
        foreach (['view-releases', 'view-transactions', 'generate-transactions'] as $slug) {
            $role->permissions()->attach(\App\Models\Access\Permission::firstOrCreate(['slug' => $slug], ['name' => $slug, 'description' => '', 'category' => 'test'])->id);
        }
        $admin = User::factory()->create(['email_verified_at' => now()]);
        $admin->roles()->attach($role);
        $form = ['year' => 2026, 'quarter' => 2, 'minimum' => 0];
        $url = route('admin.releases.settlement.preview');

        $this->row(100000, 'X1');
        $this->generate();
        $this->row(50000, 'X2');
        $this->actingAs($admin)->post($url, $form)->assertOk()->assertSee('Added to transaction #'.Settlement::value('id'), false);

        Settlement::query()->update(['status' => 'transferred']);
        $this->actingAs($admin)->post($url, $form)->assertOk()->assertSee('already paid or closed');
        app(SettlementService::class)->finalizeAggregatorSettlements();

        $rows = $this->actingAs($admin)->getJson('/admin/releases/transaction/_ajax/data?year=2026')->assertOk()->json('results');
        $this->assertSame([false, true], array_column($rows, 'follow_up'));
    }

    private function staff(array $slugs): User
    {
        $role = \App\Models\Access\Role::create(['name' => 'R'.uniqid(), 'description' => 'Test']);
        foreach ($slugs as $slug) {
            $role->permissions()->attach(\App\Models\Access\Permission::firstOrCreate(['slug' => $slug], ['name' => $slug, 'description' => '', 'category' => 'test'])->id);
        }
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->roles()->attach($role);

        return $user;
    }

    public function test_a_changed_share_applies_only_from_the_chosen_month(): void
    {
        $this->row(100000, 'X1');
        $profile = \App\Models\User\Profile::firstOrFail();
        $profile->forceFill(['aggregator_rate' => 70])->saveQuietly();

        $profile->rateEffectiveFrom = '2026-07-01';
        $profile->update(['aggregator_rate' => 80]);

        $fresh = \App\Models\User\Profile::find($profile->id);
        $this->assertEquals(70, $fresh->aggregatorRateFor('2026-06-01'));
        $this->assertEquals(80, $fresh->aggregatorRateFor('2026-07-01'));
    }

    public function test_the_chosen_currency_must_match_the_file(): void
    {
        ReportService::checkCurrency([['currency_code' => 'usd']], 'USD');
        ReportService::checkCurrency([['quantity' => 1]], 'IDR');
        $this->assertStringContainsString('EUR', $this->refused(fn () => ReportService::checkCurrency([['currency_code' => 'EUR']], 'USD')));
    }

    public function test_one_report_can_be_rechecked_and_lists_what_is_unowned(): void
    {
        $this->row(100000, 'X1');
        $report = \App\Models\Reporting\ReportImport::firstOrFail();
        DB::table('report_rows')->update(['status' => 'incomplete', 'profileid' => null, 'trackid' => null, 'isrc' => 'NOPE', 'track_title' => '=1+1']);
        $admin = $this->staff(['view-releases', 'view-reporting', 'upload-reporting']);

        $csv = $this->actingAs($admin)->get(route('admin.releases.reporting.unowned', $report->id))->assertOk()->streamedContent();
        $this->assertStringContainsString('NOPE', $csv);
        $this->assertStringContainsString("'=1+1", $csv);
        $this->actingAs($admin)->get(route('admin.releases.reporting.show', $report->id))->assertOk()->assertSee('/recheck', false);
        $this->actingAs($admin)->post(route('admin.releases.reporting.recheck_one', $report->id))->assertRedirect();
    }

    public function test_an_aggregator_added_in_settings_can_be_read(): void
    {
        $admin = $this->staff(['manage-settings']);
        $headers = ['Period', 'Sold In', 'Store', 'Land', 'Singer', 'Song', 'Barcode', 'Code', 'Units', 'Money'];
        $sheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet->getActiveSheet()->fromArray([$headers, ['2026-06', '2026-05', 'Spotify', 'ID', 'A', 'B', '123', 'X1', 2, 5.5]]);
        $path = tempnam(sys_get_temp_dir(), 'ag').'.xlsx';
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($sheet))->save($path);
        $file = new \Illuminate\Http\UploadedFile($path, 'sample.xlsx', null, null, true);

        $this->actingAs($admin)->post(route('admin.settings.aggregators.sample'), ['name' => 'Tune Co', 'sample' => $file])
            ->assertSessionHas('aggregator_sample');
        $this->actingAs($admin)->get(route('admin.settings.index'))->assertOk()->assertSee('Barcode');

        $columns = array_combine(array_keys(array_filter(\App\Support\Aggregators::FIELDS)), $headers);
        $this->actingAs($admin)->post(route('admin.settings.aggregators.store'), ['name' => 'Tune Co', 'columns' => $columns])->assertSessionHasNoErrors();
        $this->assertSame('Tune Co', \App\Support\Aggregators::all()['tune-co']);

        $read = fn (string $method, ...$args) => (new \ReflectionMethod(ReportService::class, $method))->invoke(null, ...$args);
        $excel = $read('validateExcelFileLokamusik', $path, null, $columns);
        $rows = $read('getExcelFileDataLokamusik', $excel['sheet'], $excel['highestRow'], $excel['highestColumn'], $excel['map']);
        $this->assertSame(['2026-06-1', 'X1', 2, ''], [$rows[0]['reporting_month'], $rows[0]['isrc'], $rows[0]['quantity'], $rows[0]['label_name']]);
        unlink($path);
    }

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

    public function test_staff_choose_the_aggregator_when_saving_a_release(): void
    {
        $rules = function (User $user) {
            $this->actingAs($user);

            return (new \App\V2\Domains\Aggregator\Requests\AdminReleaseRequest())->rules();
        };

        $this->assertArrayHasKey('aggregator', $rules($this->staff(['manage-releases-status'])));
        // without the permission the field is dropped, and the stored value stays
        $this->assertArrayNotHasKey('aggregator', $rules($this->staff(['view-releases'])));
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
