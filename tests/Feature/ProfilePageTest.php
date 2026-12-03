<?php

namespace Tests\Feature;

use App\Models\User\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfilePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_shows_its_data_with_identity_numbers_masked(): void
    {
        $user = User::create(['name' => 'Uji', 'email' => 'profil@example.test', 'password' => 'secret-pass']);
        $user->forceFill(['email_verified_at' => now()])->save();
        $user->profile()->create(['firstname' => 'UJI', 'lastname' => 'PROFIL', 'phone' => '6281200000000', 'is_company' => 0, 'status' => 'verified',
            'ktp_num' => '3171234567890009', 'address1' => 'Jalan Uji', 'zip' => '12345', 'country' => 'ID', 'bankname' => 'BANK UJI', 'bankbranch' => 'x', 'accountname' => 'UJI', 'accountnumber' => '9988776655']);

        $this->actingAs($user->fresh())->get('/profile')->assertOk()
            ->assertSee('UJI PROFIL')->assertSee('Terverifikasi')->assertSee('BANK UJI')->assertSee('id="profile-verification"', false)
            ->assertDontSee('<dd>3171234567890009</dd>', false)->assertDontSee('<dd>9988776655</dd>', false);
    }
}
