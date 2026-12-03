<?php

namespace Tests\Feature;

use App\Models\Access\Role;
use App\Models\User\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RegisterTakeoverTest extends TestCase
{
    use RefreshDatabase;

    public function test_registering_cannot_overwrite_a_role_holder_without_profile(): void
    {
        Notification::fake();
        $staff = User::create(['name' => 'Staff', 'email' => 'staff@example.test', 'password' => 'original-hash']);
        $staff->roles()->attach(Role::create(['name' => 'Test role'])->id);
        $original = $staff->fresh()->password;

        $image = imagecreatetruecolor(20, 20); // black, so it is not a blank signature
        ob_start();
        imagepng($image);
        $signature = 'data:image/png;base64,' . base64_encode(ob_get_clean());

        $this->postJson('/register', [
            'registrationtype' => 'personal', 'firstname' => 'X', 'email' => 'staff@example.test', 'phone' => '+6281234567890',
            'ktp_num' => '3171234567890009', 'npwppersonal_num' => '123456789012345', 'address1' => 'x', 'zip' => '1',
            'country' => 'SG', 'city' => 'x', 'state' => 'x', 'bankname' => 'x', 'bankbranch' => 'x',
            'bankaccountname' => 'x', 'bankaccountnumber' => '1', 'password' => 'attacker-pass',
            'password_confirmation' => 'attacker-pass', 'signature' => $signature,
            'ktp' => UploadedFile::fake()->image('ktp.jpg'),
            'npwppersonal' => UploadedFile::fake()->image('npwp.png'),
        ])->assertStatus(422)->assertJsonPath('errors.0', 'The email address has already been taken.');

        $this->assertSame($original, $staff->fresh()->password);
        $this->assertGuest();
    }

    public function test_registration_documents_must_be_images(): void
    {
        $this->postJson('/register', ['ktp' => UploadedFile::fake()->create('ktp.pdf', 10, 'application/pdf')])
            ->assertStatus(422)->assertJsonValidationErrors('ktp');
    }

    public function test_company_legal_documents_may_be_pdf(): void
    {
        $pdf = fn () => UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf');

        $this->postJson('/register', ['registrationtype' => 'company', 'nibcompany' => $pdf(), 'deed' => $pdf(), 'establishment' => $pdf(), 'npwpcompany' => $pdf()])
            ->assertStatus(422)->assertJsonValidationErrors('npwpcompany')
            ->assertJsonMissingValidationErrors(['nibcompany', 'deed', 'establishment']);
    }
}
