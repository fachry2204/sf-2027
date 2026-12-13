<?php

namespace Tests\Feature;

use App\Models\User\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EarningsRangeTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_period_filter_changes_the_period_figure_only(): void
    {
        $user = User::create(['name' => 'Saya', 'email' => uniqid().'@example.test', 'password' => 'secret-pass']);
        $user->forceFill(['email_verified_at' => now()])->save();
        $user->profile()->create(['firstname' => 'Saya', 'phone' => '', 'is_company' => 0, 'status' => 'verified', 'feature_aggregator' => 1,
            'address1' => 'x', 'zip' => '1', 'country' => 'ID', 'bankname' => 'BCA', 'bankbranch' => 'x', 'accountname' => 'Saya', 'accountnumber' => '1']);
        $user = $user->fresh();
        foreach (['2025-01-01' => 1000, '2026-05-01' => 200, '2026-06-01' => 30] as $month => $amount) {
            DB::table('report_aggregate_monthly')->insert(['profileid' => $user->profile->id, 'reporting_month' => $month, 'sales_month' => $month, 'quantity' => 1, 'client_rupiah_exact' => $amount, 'rupiah_exact' => $amount]);
        }
        $period = function (string $query) use ($user) {
            $page = $this->actingAs($user)->get('/earnings'.$query)->assertOk();
            $this->assertSame(1230.0, $page->viewData('totalEarnings'));

            return $page->viewData('periodEarnings');
        };

        $this->assertSame(230.0, $period(''));
        $this->assertSame(1230.0, $period('?range=all'));
        $this->assertSame(1000.0, $period('?range=custom&from=2025-01&to=2025-03'));
        $this->assertSame(200.0, $period('?range=custom&from=2026-05&to=2026-05'));
    }
}
