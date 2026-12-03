<?php

namespace Tests\Feature;

use App\Models\User\Profile;
use App\Models\User\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegisterIdentityTest extends TestCase
{
    use RefreshDatabase;

    private function existingPersonalProfile(): void
    {
        $user = User::create(['name' => 'A', 'email' => 'a@example.test', 'password' => 'x']);
        $user->profile()->create([
            'firstname' => 'A', 'lastname' => 'B', 'phone' => '08', 'address1' => 'x', 'city' => 'x', 'state' => 'x',
            'zip' => '1', 'country' => 'ID', 'bankname' => 'x', 'bankbranch' => 'x', 'accountname' => 'x', 'accountnumber' => '1',
            'is_company' => false, 'ktp_num' => '3171.2345-6789 0001', 'npwppersonal_num' => '12.345.678.9-012.000',
        ]);
    }

    public function test_same_type_is_blocked_whatever_the_punctuation(): void
    {
        $this->existingPersonalProfile();

        $this->postJson('/register/check-identity', ['registrationtype' => 'personal', 'ktp_num' => '3171234567890001'])
            ->assertStatus(422)
            ->assertJsonPath('errors.ktp_num.0', 'Tidak bisa mendaftar: nomor KTP ini sudah pernah mendaftar akun sebagai Personal.');
    }

    public function test_registered_npwp_is_blocked_for_both_account_types(): void
    {
        $this->existingPersonalProfile();
        $blocked = 'Tidak bisa mendaftar: nomor NPWP ini sudah pernah mendaftar akun sebagai Personal.';

        $this->assertSame(['npwppersonal_num' => [$blocked]], Profile::identityDuplicates('personal', null, '123456789012000'));
        $this->assertSame(['npwpcompany_num' => [$blocked]], Profile::identityDuplicates('company', null, '123456789012000'));
    }

    public function test_ktp_and_nib_are_blocked_across_account_types(): void
    {
        $this->existingPersonalProfile();
        Profile::query()->update(['nibcompany_num' => '9120-001']);

        $errors = Profile::identityDuplicates('company', '3171234567890001', null, '9120001');
        $this->assertSame(['ktp_num', 'nibcompany_num'], array_keys($errors));
    }

    public function test_taken_email_is_reported_and_a_new_one_is_not(): void
    {
        $this->existingPersonalProfile();

        $this->postJson('/register/check-identity', ['registrationtype' => 'personal', 'email' => 'a@example.test'])
            ->assertStatus(422)->assertJsonStructure(['errors' => ['email']]);
        $this->postJson('/register/check-identity', ['registrationtype' => 'personal', 'email' => 'new@example.test'])->assertOk();
    }

    public function test_placeholder_and_new_numbers_pass(): void
    {
        $this->existingPersonalProfile();

        $this->assertSame([], Profile::identityDuplicates('personal', '9999999999999999', '000000000000000'));
        $this->postJson('/register/check-identity', ['registrationtype' => 'personal', 'ktp_num' => '3171234567890002'])->assertOk();
    }
}
