<?php

namespace Tests\Feature\V2;

use App\Models\Access\Permission;
use App\Models\Access\Role;
use App\Models\File;
use App\Models\User\Profile;
use App\Models\User\User;
use App\V2\Domains\Publishing\Models\Member;
use App\V2\Domains\Publishing\Models\Publishing;
use App\V2\Domains\Publishing\Models\PublishingTrack;
use App\V2\Domains\Publishing\Models\Signee;
use App\V2\Domains\Publishing\Models\SigningRound;
use App\V2\Domains\Publishing\Models\SplitSheet;
use App\V2\Domains\Publishing\Models\SplitSheetEstablishment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/** Admin create/edit/delete of v2 publishing requests on a customer's behalf. */
class AdminPublishingCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_without_a_customer_profile_can_open_the_new_publishing_form(): void
    {
        $admin = $this->staff(['create-publishing', 'view-publishing']);
        $admin->profile->delete();

        $this->actingAs($admin->fresh())
            ->getJson(route('session.v2.admin.publishing.form'))
            ->assertOk()
            ->assertJsonPath('scope', 'admin')
            ->assertJsonPath('releases', [])
            ->assertJsonPath('requestedTrackIds', []);
    }

    public function test_selected_customers_identity_is_used_for_the_publishing_roster(): void
    {
        $admin = $this->staff(['create-publishing', 'view-publishing']);
        $customer = User::factory()->create();
        $profile = $this->createProfile($customer);

        $this->actingAs($admin)
            ->getJson(route('session.v2.admin.publishing.form', ['profileid' => $profile->id]))
            ->assertOk()
            ->assertJsonPath('currentUser.id', $customer->id)
            ->assertJsonPath('currentUser.email', $customer->email);
    }

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('_genres')->insert(['id' => 1, 'name' => 'Pop', 'is_active' => 1]);
    }

    private function createProfile(User $user, array $overrides = []): Profile
    {
        $profile = new Profile(array_merge([
            'firstname' => 'Creator', 'lastname' => 'User',
            'phone' => '1234567890', 'country' => 'ID',
            'address1' => 'A', 'city' => 'C', 'state' => 'S',
            'zip' => '12345', 'bankname' => 'B', 'bankbranch' => 'BB',
            'accountname' => 'A', 'accountnumber' => '1',
            'feature_publishing' => 1, 'status' => 'verified',
        ], $overrides));
        $profile->userid = $user->id;
        $profile->save();

        return $profile;
    }

    /** @param array<int,string> $slugs */
    private function staff(array $slugs): User
    {
        $user = User::factory()->create();
        $this->createProfile($user, ['feature_publishing' => 0]);

        $role = Role::firstOrCreate(['name' => 'Role '.implode('-', $slugs)], ['description' => 'test']);
        foreach ($slugs as $slug) {
            $permission = Permission::firstOrCreate(
                ['slug' => $slug],
                ['name' => $slug, 'description' => '', 'category' => 'test'],
            );
            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }
        $user->roles()->syncWithoutDetaching([$role->id]);

        return $user->fresh();
    }

    private function actingAsJson(User $user)
    {
        session()->start();

        return $this->actingAs($user)
            ->withHeader('X-CSRF-TOKEN', csrf_token())
            ->withHeader('Accept', 'application/json')
            ->withHeader('X-Requested-With', 'XMLHttpRequest');
    }

    /**
     * Complete enough for the non-draft tier.
     *
     * Staff saves used to be validated by an all-nullable rule set; they now
     * inherit the customer's, judged through the record's OWNER. So this needs
     * sample and primaryartists, and the single songwriter must BE the owner —
     * the owner-first rule asks whether the account holder is listed, and these
     * tests are about status and field preservation, not about failing it.
     */
    private function payload(int $profileId, array $overrides = []): array
    {
        $ownerEmail = Profile::with('user')->find($profileId)?->user?->email ?? 'w1@example.com';

        return array_merge([
            'profileid' => $profileId,
            'status' => 'draft',
            'source' => 'manual_entry',
            'title' => 'Staff Song',
            'sample' => 'https://example.com/sample.mp3',
            'primaryartists' => [['name' => 'Artist One', 'social' => 'https://instagram.com/a1']],
            'performer' => 'Someone',
            'duration_minute' => 3,
            'duration_second' => 30,
            'genre' => 1,
            'language' => 'id',
            'isrc' => 'IDAAA2600777',
            'accept_terms' => 'on',
            'songwriters' => [
                ['name' => 'Writer One', 'email' => $ownerEmail, 'phone' => '0800', 'role' => 'author_composer', 'share' => 100],
            ],
        ], $overrides);
    }

    private function makeRequest(int $profileId, array $overrides = []): Publishing
    {
        return Publishing::create(array_merge([
            'profileid' => $profileId, 'title' => 'Req', 'status' => 'pending',
            'source' => 'manual_entry', 'language' => 'id',
        ], $overrides));
    }

    /* ------------------------------------------------------------------ */

    public function test_admin_creates_a_request_for_another_profile(): void
    {
        $customer = User::factory()->create();
        $customerProfile = $this->createProfile($customer);
        $admin = $this->staff(['create-publishing']);

        $this->actingAsJson($admin)
            ->post('/v2/session/admin/publishing', $this->payload($customerProfile->id))
            ->assertStatus(200);

        $request = Publishing::where('title', 'Staff Song')->firstOrFail();
        $this->assertSame((int) $customerProfile->id, (int) $request->profileid);
    }

    public function test_admin_creates_for_a_company_profile(): void
    {
        // canRequestPublishing() blocks companies for customers. Staff acting on
        // their behalf bypass it (brainstorm decision 2).
        $customer = User::factory()->create();
        $customerProfile = $this->createProfile($customer, [
            'is_company' => 1, 'companyname' => 'Label Co', 'position' => 'direktur',
        ]);
        $admin = $this->staff(['create-publishing']);

        $this->actingAsJson($admin)
            ->post('/v2/session/admin/publishing', $this->payload($customerProfile->id))
            ->assertStatus(200);

        $this->assertDatabaseHas('publishings', ['profileid' => $customerProfile->id, 'title' => 'Staff Song']);
    }

    public function test_admin_can_reuse_a_sheets_existing_recording_isrc(): void
    {
        $customer = User::factory()->create(['email' => 'owner@example.com']);
        $profile = $this->createProfile($customer);

        $sheet = SplitSheet::create([
            'profileid' => $profile->id, 'title' => 'Agreed',
            'internal_number' => 'SS-000700', 'state' => 'established',
        ]);
        Member::create([
            'split_sheet_id' => $sheet->id, 'name' => 'Owner',
            'role' => 'author', 'share' => 100, 'email' => 'owner@example.com',
        ]);

        // A prior completed request already described this sheet's recording.
        PublishingTrack::create([
            'profileid' => $profile->id,
            'split_sheet_id' => $sheet->id,
            'title' => 'Staff Song',
            'isrc' => 'IDAAA2600777',
        ]);

        $admin = $this->staff(['create-publishing']);

        $this->actingAsJson($admin)
            ->post('/v2/session/admin/publishing', $this->payload($profile->id, [
                'split_sheet_id' => $sheet->id,
                'isrc' => 'IDAAA2600777',
            ]))
            ->assertStatus(200);

        $this->assertDatabaseHas('publishings', ['profileid' => $profile->id, 'isrc' => 'IDAAA2600777']);
    }

    public function test_admin_isrc_rule_still_refuses_a_cross_profile_claim(): void
    {
        $ownerA = User::factory()->create(['email' => 'a@example.com']);
        $profileA = $this->createProfile($ownerA);
        $sheetA = SplitSheet::create([
            'profileid' => $profileA->id, 'title' => 'A',
            'internal_number' => 'SS-000710', 'state' => 'established',
        ]);
        PublishingTrack::create([
            'profileid' => $profileA->id,
            'split_sheet_id' => $sheetA->id,
            'title' => 'A Song',
            'isrc' => 'IDAAA2600888',
        ]);

        $ownerB = User::factory()->create(['email' => 'b@example.com']);
        $profileB = $this->createProfile($ownerB);

        $admin = $this->staff(['create-publishing']);

        $this->actingAsJson($admin)
            ->post('/v2/session/admin/publishing', $this->payload($profileB->id, [
                'isrc' => 'IDAAA2600888',
            ]))
            ->assertStatus(422)
            ->assertJsonPath('errors.isrc.0', 'This recording identifier is not available. Contact support.');
    }

    public function test_admin_create_with_a_non_draft_status_fills_the_lifecycle_timestamps(): void
    {
        $customer = User::factory()->create();
        $customerProfile = $this->createProfile($customer);
        $admin = $this->staff(['create-publishing']);

        $this->actingAsJson($admin)
            ->post('/v2/session/admin/publishing', $this->payload($customerProfile->id, [
                'status' => 'pending',
            ]))
            ->assertStatus(200);

        $publishing = Publishing::where('profileid', $customerProfile->id)->firstOrFail();
        $this->assertNotNull($publishing->published_at);
        $this->assertNotNull($publishing->due_date);
        $this->assertNull($publishing->finished_at);
        $this->assertNotNull($publishing->contract_expired_at);
        $this->assertFalse((bool) $publishing->contract_auto_renew);
    }

    public function test_admin_create_with_draft_status_leaves_timestamps_empty(): void
    {
        $customer = User::factory()->create();
        $customerProfile = $this->createProfile($customer);
        $admin = $this->staff(['create-publishing']);

        $this->actingAsJson($admin)
            ->post('/v2/session/admin/publishing', $this->payload($customerProfile->id, [
                'status' => 'draft',
            ]))
            ->assertStatus(200);

        $publishing = Publishing::where('profileid', $customerProfile->id)->firstOrFail();
        $this->assertNull($publishing->published_at);
        $this->assertNull($publishing->due_date);
        $this->assertNull($publishing->finished_at);
        $this->assertNull($publishing->contract_expired_at);
    }

    public function test_admin_edits_a_completed_request(): void
    {
        $customer = User::factory()->create();
        $customerProfile = $this->createProfile($customer);
        $request = $this->makeRequest($customerProfile->id, ['status' => 'completed']);
        $admin = $this->staff(['edit-publishing', 'manage-publishing-status']);

        $this->actingAsJson($admin)
            ->put("/v2/session/admin/publishing/{$request->id}", $this->payload($customerProfile->id, [
                'title' => 'Fixed Title', 'status' => 'completed',
            ]))
            ->assertStatus(200);

        $this->assertSame('Fixed Title', $request->fresh()->title);
    }

    public function test_editing_a_completed_request_keeps_its_sheet_link_and_reason(): void
    {
        $customer = User::factory()->create();
        $customerProfile = $this->createProfile($customer);

        $sheet = SplitSheet::create([
            'profileid' => $customerProfile->id, 'title' => 'Established',
            'internal_number' => 'SS-000700', 'state' => 'established',
        ]);

        $request = $this->makeRequest($customerProfile->id, [
            'status' => 'completed', 'split_sheet_id' => $sheet->id, 'reason' => 'Earlier note',
        ]);

        $admin = $this->staff(['edit-publishing', 'manage-publishing-status']);

        // A correction, not a restart: the payload carries no split_sheet_id.
        $this->actingAsJson($admin)
            ->put("/v2/session/admin/publishing/{$request->id}", $this->payload($customerProfile->id, [
                'title' => 'Corrected Title', 'status' => 'completed',
            ]))
            ->assertStatus(200);

        $request->refresh();
        $this->assertSame('Corrected Title', $request->title);
        // The sheet this request established still governs royalty splits.
        $this->assertSame((int) $sheet->id, (int) $request->split_sheet_id);
        $this->assertSame('Earlier note', $request->reason);
    }

    public function test_editing_a_rejected_request_does_clear_its_reason(): void
    {
        $customer = User::factory()->create();
        $customerProfile = $this->createProfile($customer);
        $request = $this->makeRequest($customerProfile->id, [
            'status' => 'rejected', 'reason' => 'Fix the shares',
        ]);

        $admin = $this->staff(['edit-publishing', 'manage-publishing-status']);

        // rejected is an EDITABLE status: this is a restart, so the old reason goes.
        $this->actingAsJson($admin)
            ->put("/v2/session/admin/publishing/{$request->id}", $this->payload($customerProfile->id, [
                'status' => 'draft',
            ]))
            ->assertStatus(200);

        $this->assertNull($request->fresh()->reason);
    }

    public function test_admin_can_set_the_four_allowed_statuses(): void
    {
        $customer = User::factory()->create();
        $customerProfile = $this->createProfile($customer);
        $admin = $this->staff(['edit-publishing', 'manage-publishing-status']);

        foreach (['pending', 'rejected', 'draft', 'review'] as $i => $status) {
            $request = $this->makeRequest($customerProfile->id, ['status' => 'draft']);

            $this->actingAsJson($admin)
                ->put("/v2/session/admin/publishing/{$request->id}", $this->payload($customerProfile->id, [
                    'status' => $status, 'isrc' => 'IDAAA26008'.str_pad((string) $i, 2, '0', STR_PAD_LEFT),
                ]))
                ->assertStatus(200);

            $this->assertSame($status, $request->fresh()->status, "failed for {$status}");
        }
    }

    /**
     * `completed` joined the refused set: it asserts that every songwriter agreed
     * a split and unlocks contract generation, so it is reachable only through
     * approval, which writes the evidence.
     */
    public function test_completed_expired_and_cancelled_are_refused(): void
    {
        $customer = User::factory()->create();
        $customerProfile = $this->createProfile($customer);
        $admin = $this->staff(['edit-publishing', 'manage-publishing-status']);

        foreach (['completed', 'expired', 'cancelled'] as $status) {
            $request = $this->makeRequest($customerProfile->id, ['status' => 'draft']);

            $this->actingAsJson($admin)
                ->put("/v2/session/admin/publishing/{$request->id}", $this->payload($customerProfile->id, ['status' => $status]))
                ->assertStatus(422, "expected {$status} to be refused")
                ->assertJsonPath('errors.status.0', 'That status cannot be set here.');
        }
    }

    /**
     * Staff must be able to correct a request in any state, and the edit form
     * always sends a status — so re-sending the one the record already has is
     * allowed even when that status could not be set from scratch.
     */
    public function test_a_completed_request_keeps_its_status_on_edit(): void
    {
        $customer = User::factory()->create();
        $customerProfile = $this->createProfile($customer);
        $request = $this->makeRequest($customerProfile->id, ['status' => 'completed']);
        $admin = $this->staff(['edit-publishing', 'manage-publishing-status']);

        $this->actingAsJson($admin)
            ->put("/v2/session/admin/publishing/{$request->id}", $this->payload($customerProfile->id, [
                'title' => 'Corrected', 'status' => 'completed',
            ]))
            ->assertStatus(200);

        $this->assertSame('completed', $request->fresh()->status);
    }

    public function test_admin_cannot_attach_another_customers_split_sheet(): void
    {
        $a = User::factory()->create();
        $aProfile = $this->createProfile($a);
        $b = User::factory()->create();
        $bProfile = $this->createProfile($b);

        // B's sheet, offered to A's request. The ownership check is scoped to the
        // owner, not bypassed for staff.
        $sheet = SplitSheet::create([
            'profileid' => $bProfile->id, 'title' => 'B Split',
            'internal_number' => 'SS-000900', 'state' => 'ready',
        ]);
        Member::create([
            'split_sheet_id' => $sheet->id, 'name' => 'M', 'role' => 'author',
            'share' => 100, 'email' => 'm@example.com',
        ]);

        $admin = $this->staff(['create-publishing']);

        $this->actingAsJson($admin)
            ->post('/v2/session/admin/publishing', $this->payload($aProfile->id, [
                'source' => 'established_split', 'split_sheet_id' => $sheet->id,
            ]))
            ->assertStatus(422)
            ->assertJsonPath('errors.split_sheet_id.0', 'The selected split sheet is not available.');
    }

    public function test_release_permissions_alone_do_not_open_publishing(): void
    {
        $customer = User::factory()->create();
        $customerProfile = $this->createProfile($customer);
        $request = $this->makeRequest($customerProfile->id);

        // Holds the full release set but nothing for publishing.
        $admin = $this->staff(['view-releases', 'create-releases', 'edit-releases', 'delete-releases']);

        $this->actingAsJson($admin)->post('/v2/session/admin/publishing', [])->assertStatus(403);
        $this->actingAsJson($admin)->put("/v2/session/admin/publishing/{$request->id}", [])->assertStatus(403);
        $this->actingAsJson($admin)->delete("/v2/session/admin/publishing/{$request->id}")->assertStatus(403);
    }

    public function test_a_customer_cannot_reach_the_admin_routes(): void
    {
        $customer = User::factory()->create();
        $profile = $this->createProfile($customer);
        $request = $this->makeRequest($profile->id);

        $this->actingAsJson($customer)->get('/v2/session/admin/publishing/form')->assertStatus(403);
        $this->actingAsJson($customer)->post('/v2/session/admin/publishing', [])->assertStatus(403);
        $this->actingAsJson($customer)->delete("/v2/session/admin/publishing/{$request->id}")->assertStatus(403);
    }

    public function test_editing_returns_the_owner_in_the_picker_options(): void
    {
        // Push the owner past the first page alphabetically. Without the ensure,
        // the picker cannot resolve its own selection to a name and silently
        // shows the placeholder, so staff cannot tell who the record belongs to.
        for ($i = 0; $i < 120; $i++) {
            $filler = User::factory()->create();
            $this->createProfile($filler, ['firstname' => 'Aaa', 'lastname' => "Filler{$i}"]);
        }

        $customer = User::factory()->create();
        $customerProfile = $this->createProfile($customer, ['firstname' => 'Zzz', 'lastname' => 'Owner']);
        $request = $this->makeRequest($customerProfile->id);

        $admin = $this->staff(['edit-publishing']);

        $response = $this->actingAsJson($admin)
            ->get("/v2/session/admin/publishing/{$request->id}/form")
            ->assertStatus(200);

        $this->assertSame((int) $customerProfile->id, $response->json('publishing.profileid'));

        $ids = array_column($response->json('options.profiles'), 'id');
        $this->assertContains((int) $customerProfile->id, $ids);
    }

    public function test_the_sheet_picker_is_scoped_to_the_selected_customer(): void
    {
        $customer = User::factory()->create();
        $customerProfile = $this->createProfile($customer);

        $sheet = SplitSheet::create([
            'profileid' => $customerProfile->id, 'title' => 'Theirs',
            'internal_number' => 'SS-000800', 'state' => 'ready',
        ]);

        $admin = $this->staff(['create-publishing']);

        // The admin's OWN sheet, which must not appear when building for someone else.
        SplitSheet::create([
            'profileid' => $admin->profile->id, 'title' => 'Mine',
            'internal_number' => 'SS-000801', 'state' => 'ready',
        ]);

        $response = $this->actingAsJson($admin)
            ->get('/v2/session/admin/publishing/split-sheets?profileid='.$customerProfile->id)
            ->assertStatus(200);

        $titles = array_column($response->json('data'), 'title');
        $this->assertSame(['Theirs'], $titles);
        // Selectable for the customer, even though the admin is neither owner nor member.
        $this->assertTrue($response->json('data.0.selectable'));
        $this->assertSame((int) $sheet->id, (int) $response->json('data.0.id'));
    }

    public function test_a_customer_cannot_scope_the_sheet_picker_to_someone_else(): void
    {
        $customer = User::factory()->create();
        $this->createProfile($customer);

        $other = User::factory()->create();
        $otherProfile = $this->createProfile($other);

        SplitSheet::create([
            'profileid' => $otherProfile->id, 'title' => 'Not Yours',
            'internal_number' => 'SS-000802', 'state' => 'ready',
        ]);

        $response = $this->actingAsJson($customer)
            ->get('/v2/session/publishing/split-sheets?profileid='.$otherProfile->id)
            ->assertStatus(200);

        $this->assertSame([], $response->json('data'));
    }

    /* ---------------------------- deletion ---------------------------- */

    private function lockedSheetRequest(Profile $profile, string $state = 'ready'): array
    {
        $sheet = SplitSheet::create([
            'profileid' => $profile->id, 'title' => 'A Split',
            'internal_number' => 'SS-000500', 'state' => $state,
            'lock_reason' => 'Locked by request #1',
        ]);

        $request = $this->makeRequest($profile->id, ['split_sheet_id' => $sheet->id]);

        $round = SigningRound::create([
            'publishing_id' => $request->id, 'round_no' => 1,
            'status' => 'open', 'split_sheet_id' => $sheet->id,
            'opened_at' => now(), 'due_date' => now()->addDays(7),
        ]);

        // publishingid is not fillable on the v2 model (it is set by the service).
        $signee = new Signee([
            'signing_round_id' => $round->id,
            'profileid' => $profile->id, 'token' => 'tok-'.$request->id,
            'full_name' => 'Writer', 'email' => 'w@example.com',
            'role' => 'author', 'share' => 100, 'status' => 'accepted',
        ]);
        $signee->publishingid = $request->id;
        $signee->save();

        $file = File::create([
            'profileid' => $profile->id,
            'owner_id' => $signee->id, 'owner_type' => \App\Models\Publishing\Signee::class,
            'type' => 'signature', 'name' => 'sig.png', 'identifier' => 'files/sig.png', 'size' => 1,
        ]);

        return [$request, $sheet, $file];
    }

    public function test_delete_releases_the_lock_on_a_non_established_sheet(): void
    {
        $customer = User::factory()->create();
        $profile = $this->createProfile($customer);
        [$request, $sheet] = $this->lockedSheetRequest($profile);

        $admin = $this->staff(['delete-publishing']);
        $this->actingAsJson($admin)->delete("/v2/session/admin/publishing/{$request->id}")->assertStatus(200);

        // Without this the customer could never edit that sheet again.
        $this->assertNull($sheet->fresh()->lock_reason);
        $this->assertNotNull($sheet->fresh());
    }

    public function test_delete_removes_signature_files(): void
    {
        $customer = User::factory()->create();
        $profile = $this->createProfile($customer);
        [$request, , $file] = $this->lockedSheetRequest($profile);

        $admin = $this->staff(['delete-publishing']);
        $this->actingAsJson($admin)->delete("/v2/session/admin/publishing/{$request->id}")->assertStatus(200);

        // The FK cascade bypasses Eloquent, so these would otherwise be orphaned
        // on disk — and they are PII (DI-1).
        $this->assertNull(File::find($file->id));
    }

    public function test_delete_keeps_an_established_sheet_and_its_evidence(): void
    {
        $customer = User::factory()->create();
        $profile = $this->createProfile($customer);
        [$request, $sheet] = $this->lockedSheetRequest($profile, 'established');

        $establishment = SplitSheetEstablishment::create([
            'split_sheet_id' => $sheet->id,
            'publishing_id' => $request->id,
            'signing_round_id' => null,
            'established_at' => now(),
            'roster' => [['name' => 'Writer', 'email' => 'w@example.com', 'share' => 100]],
        ]);

        $evidence = File::create([
            'profileid' => $profile->id,
            'owner_id' => $establishment->id, 'owner_type' => SplitSheetEstablishment::class,
            'type' => 'signature', 'name' => 'sig.png', 'identifier' => 'files/sig2.png', 'size' => 1,
        ]);

        $admin = $this->staff(['delete-publishing']);
        $this->actingAsJson($admin)->delete("/v2/session/admin/publishing/{$request->id}")->assertStatus(200);

        $this->assertNull(Publishing::find($request->id));
        // The sheet still governs royalty splits, so the proof of agreement lives on.
        $this->assertNotNull($sheet->fresh());
        $this->assertNotNull(SplitSheetEstablishment::find($establishment->id));
        $this->assertNotNull(File::find($evidence->id));
    }

    public function test_delete_preserves_the_establishing_rounds_signatures(): void
    {
        $customer = User::factory()->create();
        $profile = $this->createProfile($customer);
        [$request, $sheet, $file] = $this->lockedSheetRequest($profile, 'established');

        $round = SigningRound::where('publishing_id', $request->id)->first();

        SplitSheetEstablishment::create([
            'split_sheet_id' => $sheet->id,
            'publishing_id' => $request->id,
            'signing_round_id' => $round->id,
            'kind' => 'established',
            'established_at' => now(),
            'roster' => [['name' => 'Writer', 'email' => 'w@example.com', 'share' => 100, 'signature_file_id' => $file->id]],
        ]);

        $admin = $this->staff(['delete-publishing']);
        $this->actingAsJson($admin)->delete("/v2/session/admin/publishing/{$request->id}")->assertStatus(200);

        // The request and signee are gone, but the establishing round's signature
        // is evidence: it survives (dangling owner_id) and stays reachable via the
        // establishment roster's signature_file_id.
        $this->assertNull(Publishing::find($request->id));
        $this->assertNotNull(File::find($file->id));
        $this->assertNotNull(SplitSheetEstablishment::where('split_sheet_id', $sheet->id)->first());
    }

    public function test_deleting_the_sheet_erases_the_evidence(): void
    {
        $customer = User::factory()->create();
        $profile = $this->createProfile($customer);

        $sheet = SplitSheet::create([
            'profileid' => $profile->id, 'title' => 'S',
            'internal_number' => 'SS-000600', 'state' => 'established',
        ]);
        $establishment = SplitSheetEstablishment::create([
            'split_sheet_id' => $sheet->id, 'established_at' => now(),
            'roster' => [['name' => 'W', 'email' => 'w@example.com', 'share' => 100]],
        ]);

        $sheet->delete();

        // The retention boundary: roster PII goes when the sheet does, not when
        // the request does.
        $this->assertNull(SplitSheetEstablishment::find($establishment->id));
    }

    public function test_delete_preview_states_what_survives(): void
    {
        $customer = User::factory()->create();
        $profile = $this->createProfile($customer);
        [$request, $sheet] = $this->lockedSheetRequest($profile, 'established');

        $admin = $this->staff(['delete-publishing']);
        $response = $this->actingAsJson($admin)
            ->get("/v2/session/admin/publishing/{$request->id}/delete-preview")
            ->assertStatus(200);

        $this->assertSame(1, $response->json('rounds'));
        $this->assertSame(1, $response->json('signatures'));
        $this->assertSame('kept', $response->json('sheet.outcome'));
        $this->assertSame($sheet->internal_number, $response->json('sheet.reference'));
    }

    public function test_delete_log_carries_no_signee_emails(): void
    {
        $customer = User::factory()->create();
        $profile = $this->createProfile($customer);
        [$request] = $this->lockedSheetRequest($profile);

        $admin = $this->staff(['delete-publishing']);

        Log::shouldReceive('info')
            ->once()
            ->withArgs(function ($message, $context = []) use ($admin) {
                if ($message !== 'Publishing request deleted.') {
                    return false;
                }

                // Counts only: logging the PII we just erased would re-introduce it.
                return $context['actor'] === 'admin'
                    && (int) $context['actor_id'] === (int) $admin->id
                    && $context['signee_count'] === 1
                    && ! str_contains(json_encode($context), '@example.com');
            });
        Log::shouldReceive('info')->zeroOrMoreTimes();
        Log::shouldReceive('warning')->zeroOrMoreTimes();
        Log::shouldReceive('error')->zeroOrMoreTimes();

        $this->actingAsJson($admin)->delete("/v2/session/admin/publishing/{$request->id}")->assertStatus(200);
    }

    public function test_admin_can_delete_from_the_listing_page_route(): void
    {
        $customer = User::factory()->create();
        $profile = $this->createProfile($customer);
        $request = $this->makeRequest($profile->id);

        $admin = $this->staff(['view-publishing', 'delete-publishing']);

        $this->actingAs($admin)
            ->delete(route('v2.admin.publishing.destroy', $request->id))
            ->assertRedirect(route('v2.admin.publishing.index'));

        $this->assertDatabaseMissing('publishings', ['id' => $request->id]);
    }

    public function test_admin_without_delete_permission_cannot_delete_from_the_listing_page_route(): void
    {
        $customer = User::factory()->create();
        $profile = $this->createProfile($customer);
        $request = $this->makeRequest($profile->id);

        $admin = $this->staff(['view-publishing']);

        $this->actingAs($admin)
            ->delete(route('v2.admin.publishing.destroy', $request->id))
            ->assertStatus(403);

        $this->assertDatabaseHas('publishings', ['id' => $request->id]);
    }
}
