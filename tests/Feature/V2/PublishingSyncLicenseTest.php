<?php

namespace Tests\Feature\V2;

use App\Models\Access\Permission;
use App\Models\Access\Role;
use App\Models\File;
use App\Models\User\Profile;
use App\Models\User\User;
use App\V2\Domains\Publishing\Models\Publishing;
use App\V2\Domains\Publishing\Models\Signee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PublishingSyncLicenseTest extends TestCase
{
    use RefreshDatabase;

    /** A small non-blank drawn signature — validateSignature() rejects an all-white image. */
    private const DRAWN_SIGNATURE = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAABQAAAAUCAIAAAAC64paAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAY0lEQVQ4jaXUQRLAIAwCwKb//zPetLUxAep9ZzRCAsDlntuWC0eEjwEYfl3b8K83q34fmOSTafM+/yrSH/+Z8VVIWt8krPZ9PAtPZfvk2WKkXmjV12uV3Lzc56d3lsH08WcNDU8ANiQEqC14AAAAAElFTkSuQmCC';

    private function admin(array $slugs): User
    {
        $admin = User::factory()->create();
        $role = Role::create(['name' => 'Admin', 'description' => 'Admin']);
        foreach ($slugs as $slug) {
            $permission = Permission::firstOrCreate(['slug' => $slug], ['name' => $slug, 'description' => '', 'category' => 'test']);
            $role->permissions()->attach($permission->id);
        }
        $admin->roles()->attach($role->id);

        return $admin;
    }

    private function profile(array $overrides = []): Profile
    {
        $user = User::factory()->create();
        $profile = new Profile(array_merge([
            'firstname' => 'Req', 'lastname' => 'User', 'phone' => '1', 'country' => 'ID',
            'address1' => 'A', 'city' => 'C', 'state' => 'S', 'zip' => '1',
            'bankname' => 'B', 'bankbranch' => 'BB', 'accountname' => 'A', 'accountnumber' => '1',
            'feature_publishing' => 1, 'sync_license_type' => 'exclusive',
        ], $overrides));
        $profile->userid = $user->id;
        $profile->save();

        return $profile;
    }

    private function request(Profile $profile, string $status): Publishing
    {
        $p = new Publishing([
            'title' => 'Song', 'language' => 'id', 'sync_license_type' => 'exclusive',
            'performer' => 'A', 'duration_minute' => 3, 'duration_second' => 0,
        ]);
        $p->profileid = $profile->id;
        $p->status = $status;
        $p->save();

        return $p;
    }

    public function test_switch_updates_profile_and_open_requests_and_logs(): void
    {
        Log::spy();
        $profile = $this->profile();
        $review = $this->request($profile, 'review');
        $draft = $this->request($profile, 'draft');
        $cancelled = $this->request($profile, 'cancelled');

        $this->actingAs($this->admin(['view-publishing', 'manage-publishing-status']))
            ->put(route('admin.publishing.sync_license', $review->id), ['sync_license_type' => 'non-exclusive'])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertSame('non-exclusive', $profile->fresh()->sync_license_type);
        $this->assertSame('non-exclusive', $review->fresh()->sync_license_type);
        $this->assertSame('non-exclusive', $draft->fresh()->sync_license_type);
        $this->assertSame('exclusive', $cancelled->fresh()->sync_license_type);
        Log::shouldHaveReceived('info')->withArgs(fn ($m) => $m === 'Admin switched synchronization licensing type.')->once();
    }

    public function test_switch_is_refused_once_a_request_is_approved(): void
    {
        $profile = $this->profile();
        $review = $this->request($profile, 'review');
        $this->request($profile, 'completed');

        $this->actingAs($this->admin(['view-publishing', 'manage-publishing-status']))
            ->put(route('admin.publishing.sync_license', $review->id), ['sync_license_type' => 'non-exclusive'])
            ->assertSessionHasErrors('sync_license_type');

        $this->assertSame('exclusive', $profile->fresh()->sync_license_type);
        $this->assertSame('exclusive', $review->fresh()->sync_license_type);
    }

    public function test_switch_is_refused_outside_review(): void
    {
        $profile = $this->profile();
        $pending = $this->request($profile, 'pending');

        $this->actingAs($this->admin(['view-publishing', 'manage-publishing-status']))
            ->put(route('admin.publishing.sync_license', $pending->id), ['sync_license_type' => 'non-exclusive'])
            ->assertSessionHasErrors('sync_license_type');
    }

    public function test_switch_needs_permission_and_valid_type(): void
    {
        $profile = $this->profile();
        $review = $this->request($profile, 'review');

        $this->actingAs($this->admin(['view-publishing']))
            ->put(route('admin.publishing.sync_license', $review->id), ['sync_license_type' => 'non-exclusive'])
            ->assertStatus(403);

        $this->actingAs($this->admin(['view-publishing', 'manage-publishing-status']))
            ->put(route('admin.publishing.sync_license', $review->id), ['sync_license_type' => 'bogus'])
            ->assertSessionHasErrors('sync_license_type');
    }

    public function test_enable_publishing_refuses_company_profiles(): void
    {
        $profile = $this->profile(['is_company' => 1, 'feature_publishing' => 0]);

        $this->actingAs($this->admin(['view-users', 'manage-user-features']))
            ->put(route('admin.users.publishing.enable', $profile->userid))
            ->assertSessionHasErrors();

        $this->assertSame(0, (int) $profile->fresh()->feature_publishing);
    }

    /** Gate #U2: the admin page shows the switch while under review, and every signature. */
    public function test_admin_show_renders_switch_button_and_signatures(): void
    {
        Storage::fake('local');
        $profile = $this->profile();
        $review = $this->request($profile, 'review');

        $round = \App\V2\Domains\Publishing\Models\SigningRound::create([
            'publishing_id' => $review->id,
            'round_no' => 1,
            'status' => 'completed',
            'opened_at' => now(),
            'due_date' => now()->addDays(5),
        ]);

        $signee = new Signee([
            'full_name' => 'Co Writer', 'email' => 'co@example.com', 'role' => 'author', 'share' => 100,
            'token' => (string) Str::uuid(), 'profileid' => $profile->id,
            'status' => 'accepted', 'accept_terms' => true, 'accepted_at' => now(),
        ]);
        $signee->publishingid = $review->id;
        $signee->signing_round_id = $round->id;
        $signee->save();

        Storage::disk('local')->put('files/co-signature.png', 'PNGDATA');
        $signature = new File([
            'disk' => 'local', 'identifier' => 'files/co-signature.png',
            'original_name' => 'Signature', 'mime_type' => 'image/png', 'size' => 7,
            'type' => 'signature', 'uploaded_at' => now(),
        ]);
        $signature->profileid = $profile->id;
        $signature->owner()->associate($signee);
        $signature->save();

        $this->actingAs($this->admin(['view-publishing', 'manage-publishing-status']))
            ->get(route('v2.admin.publishing.show', $review->id))
            ->assertStatus(200)
            ->assertSee('Switch to Non-Exclusive')
            ->assertSee('alt="Signature"', false)
            ->assertSee('/file/access/', false);
    }

    /** Gate #U1: an admin changing a profile to company turns publishing off. */
    public function test_admin_changing_profile_to_company_turns_publishing_off(): void
    {
        $profile = $this->profile(['feature_publishing' => 1, 'is_company' => 0]);

        $this->actingAs($this->admin(['view-users', 'edit-users']))
            ->put(route('admin.users.update', $profile->userid), [
                'registrationtype' => 'company',
                'companyname' => 'Acme', 'position' => 'direktur',
                'nibcompany_num' => '123', 'npwpcompany_num' => '456',
                'firstname' => 'Req', 'lastname' => 'User', 'phone' => '+6281234567890', 'ktp_num' => '3201',
                'address1' => 'A', 'city' => 'C', 'state' => 'S', 'zip' => '1', 'country' => 'SG',
                'bankname' => 'B', 'bankbranch' => 'BB', 'accountname' => 'A', 'accountnumber' => '1',
            ])
            ->assertSessionHasNoErrors();

        $fresh = $profile->fresh();
        $this->assertSame(1, (int) $fresh->is_company);
        $this->assertSame(0, (int) $fresh->feature_publishing);
    }

    /** Gate #U1: registering as a company leaves publishing off. */
    public function test_registering_as_company_leaves_publishing_off(): void
    {
        Storage::fake('local');
        $doc = fn (string $name) => UploadedFile::fake()->image($name);

        $response = $this->post('/register', [
            'registrationtype' => 'company',
            'companyname' => 'Acme', 'position' => 'direktur',
            'nibcompany_num' => '123', 'npwpcompany_num' => '456',
            'firstname' => 'New', 'lastname' => 'Company', 'email' => 'company@example.com',
            'phone' => '+6281234567890', 'ktp_num' => '3201',
            'address1' => 'A', 'city' => 'C', 'state' => 'S', 'zip' => '1', 'country' => 'SG',
            'bankname' => 'B', 'bankbranch' => 'BB', 'bankaccountname' => 'A', 'bankaccountnumber' => '1',
            'password' => 'secret-pass-123', 'password_confirmation' => 'secret-pass-123',
            'ktp' => $doc('ktp.jpg'), 'nibcompany' => $doc('nib.jpg'), 'npwpcompany' => $doc('npwp.jpg'),
            'deed' => $doc('deed.jpg'), 'establishment' => $doc('est.jpg'),
            'signature' => self::DRAWN_SIGNATURE,
        ]);
        $response->assertStatus(201);

        $profile = User::where('email', 'company@example.com')->firstOrFail()->profile;
        $this->assertSame(1, (int) $profile->is_company);
        $this->assertSame(0, (int) $profile->feature_publishing);
    }
}
