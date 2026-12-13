<?php

namespace Tests\Feature;

use App\Models\Settlement\Item;
use App\Models\Settlement\Settlement;
use App\Models\User\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ArtistTransactionsTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $name): User
    {
        $user = User::create(['name' => $name, 'email' => uniqid().'@example.test', 'password' => 'secret-pass']);
        $user->forceFill(['email_verified_at' => now()])->save();
        $user->profile()->create(['firstname' => $name, 'phone' => '', 'is_company' => 0, 'status' => 'verified', 'feature_aggregator' => 1,
            'address1' => 'x', 'zip' => '1', 'country' => 'ID', 'bankname' => 'BCA', 'bankbranch' => 'x', 'accountname' => $name, 'accountnumber' => '1234567890']);

        return $user->fresh();
    }

    private function settlement(User $u, string $status, float $subtotal): Settlement
    {
        $p = $u->profile;
        $tax = round($subtotal * -0.025);
        $s = new Settlement(['profileid' => $p->id, 'type' => 'aggregator', 'quarter' => 1, 'year' => 2026, 'gross' => $subtotal * 1.3, 'aggregator' => $subtotal * 0.3,
            'subtotal' => $subtotal, 'tax' => $tax, 'tax2' => 0, 'total' => $subtotal + $tax, 'taxrate' => -2.5, 'taxrate2' => 0, 'status' => $status, 'skip_carryover_check' => true]);
        $s->recipient_id = $p->id;
        $s->recipient_type = get_class($p);
        $s->save();
        Item::create(['settlementid' => $s->id, 'profileid' => $p->id, 'type' => 'revenue', 'relid' => 0, 'description' => 'Royalty January 2026', 'gross' => $subtotal * 1.3, 'aggregator' => $subtotal * 0.3, 'amount' => $subtotal, 'taxed' => true]);

        return $s;
    }

    public function test_list_shows_only_own_settlements(): void
    {
        $me = $this->user('SAYA');
        $this->settlement($me, 'transferred', 40000);
        $this->settlement($this->user('LAIN'), 'transferred', 99000);

        $this->actingAs($me)->get('/transactions')->assertOk()->assertSee('Rp 39.000')->assertDontSee('96.525');
    }

    public function test_detail_shows_tax_lines_and_blocks_other_artists(): void
    {
        $me = $this->user('SAYA');
        $mine = $this->settlement($me, 'transferred', 40000);
        $other = $this->settlement($this->user('LAIN'), 'transferred', 99000);

        $this->actingAs($me)->get('/transactions/'.$mine->id)->assertOk()
            ->assertSee('Rincian pendapatan')->assertSee('PPh 21')->assertSee('-1.000')->assertSee('39.000')->assertSee('Total Pendapatan Keseluruhan')->assertSee('••••••7890');
        $this->actingAs($me)->get('/transactions/'.$other->id)->assertRedirect(route('settlements.index'));
    }

    public function test_empty_list_renders(): void
    {
        $this->actingAs($this->user('BARU'))->get('/transactions')->assertOk();
    }
}
