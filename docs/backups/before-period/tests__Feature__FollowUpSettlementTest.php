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

    public function test_a_report_uploaded_again_is_recognised(): void
    {
        $this->row(100000, 'X1');
        $same = ['isrc' => 'X1', 'platform' => 'Spotify', 'region' => 'ID', 'reporting_month' => '2026-06-01', 'sales_month' => '2026-06-01', 'quantity' => 1, 'net_revenue' => 100000.0];

        $this->assertSame('juni.xlsx', ReportService::repeatOf([$same], 'lokamusik')['filename']);
        $this->assertNull(ReportService::repeatOf([['isrc' => 'X9'] + $same], 'lokamusik'));
        $this->assertNull(ReportService::repeatOf([$same], 'soundon'));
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
}
