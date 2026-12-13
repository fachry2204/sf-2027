<?php

namespace Tests\Feature;

use App\Models\User\User;
use App\Services\ArtistAnalyticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ArtistPromoPlanTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_artist_without_report_data_still_gets_a_full_plan(): void
    {
        $user = User::create(['name' => 'Baru', 'email' => uniqid().'@example.test', 'password' => 'secret-pass']);
        $user->profile()->create(['firstname' => 'Baru', 'phone' => '', 'is_company' => 0, 'status' => 'verified', 'feature_aggregator' => 1,
            'address1' => 'x', 'zip' => '1', 'country' => 'ID', 'bankname' => 'BCA', 'bankbranch' => 'x', 'accountname' => 'Baru', 'accountnumber' => '1']);

        $promo = app(ArtistAnalyticsService::class)->build($user->fresh()->profile->id, '6')['promo'];

        $this->assertCount(7, $promo['social']);
        $this->assertCount(4, $promo['marketing']);
        $this->assertSame(['Spotify', 'TikTok', 'YouTube'], $promo['platforms']->pluck('name')->all());
        $this->assertStringNotContainsString(':song', implode(' ', array_column($promo['social'], 'idea')));
    }
}
