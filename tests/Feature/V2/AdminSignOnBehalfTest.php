<?php

namespace Tests\Feature\V2;

use App\Models\Access\Permission;
use App\Models\Access\Role;
use App\Models\User\Profile;
use App\Models\User\User;
use App\V2\Domains\Publishing\Models\Publishing;
use App\V2\Domains\Publishing\Models\PublishingHistory;
use App\V2\Domains\Publishing\Models\SplitSheetEstablishment;
use App\V2\Domains\Publishing\Services\SigningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\V2\Concerns\CompletesPublishingReview;
use Tests\TestCase;

/**
 * Staff recording a signature for a songwriter who has not signed.
 *
 * This replaces staff opening the guest token link, which carried no admin
 * scope: the row came out indistinguishable from the songwriter's own act, and
 * approval then froze that misattribution into the evidence roster.
 */
class AdminSignOnBehalfTest extends TestCase
{
    use CompletesPublishingReview;
    use RefreshDatabase;

    private int $isrcSeq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('_genres')->insert(['id' => 1, 'name' => 'Pop', 'is_active' => 1]);
        Storage::fake('files');
    }

    private function createProfile(User $user): Profile
    {
        $profile = new Profile([
            'firstname' => 'Creator', 'lastname' => 'User',
            'phone' => '1234567890', 'country' => 'ID',
            'address1' => 'A', 'city' => 'C', 'state' => 'S',
            'zip' => '12345', 'bankname' => 'B', 'bankbranch' => 'BB',
            'accountname' => 'A', 'accountnumber' => '1',
            'feature_publishing' => 1, 'status' => 'verified',
        ]);
        $profile->userid = $user->id;
        $profile->save();

        return $profile;
    }

    private function actingAsUser(User $user)
    {
        session()->start();

        return $this->actingAs($user)
            ->withHeader('X-CSRF-TOKEN', csrf_token())
            ->withHeader('Accept', 'application/json')
            ->withHeader('X-Requested-With', 'XMLHttpRequest');
    }

    private function admin(array $slugs = ['view-publishing', 'sign-publishing-on-behalf']): User
    {
        $admin = User::factory()->create();
        $role = Role::create(['name' => 'Admin '.uniqid(), 'description' => 'Admin']);
        foreach ($slugs as $slug) {
            $permission = Permission::firstOrCreate(
                ['slug' => $slug],
                ['name' => $slug, 'description' => '', 'category' => 'test'],
            );
            $role->permissions()->attach($permission->id);
        }
        $admin->roles()->attach($role->id);

        return $admin->fresh();
    }

    private function payload(User $user): array
    {
        return [
            'status' => 'pending',
            'source' => 'manual_entry',
            'title' => 'Manual Song',
            'language' => 'id',
            'isrc' => 'IDAAA26'.str_pad((string) ++$this->isrcSeq, 5, '0', STR_PAD_LEFT),
            'sample' => 'https://example.com/sample.mp3',
            'genre' => 1,
            'duration_minute' => 3,
            'duration_second' => 45,
            'primaryartists' => [['name' => 'Artist One', 'social' => 'https://instagram.com/a1']],
            'accept_terms' => 'on',
            'songwriters' => [
                ['name' => $user->full_name, 'email' => $user->email, 'phone' => '0800', 'role' => 'author', 'share' => 50],
                ['name' => 'Co Writer', 'email' => 'co@example.com', 'phone' => '0801', 'role' => 'composer', 'share' => 50],
            ],
        ];
    }

    /** A submitted request with one signee still pending. */
    private function pendingRequest(User $user): Publishing
    {
        $id = $this->postJson('/v2/session/publishing', $this->payload($user))
            ->assertStatus(200)->json('id');

        return Publishing::findOrFail($id);
    }

    private function sign(User $admin, int $signeeId, array $data = [], ?UploadedFile $file = null)
    {
        $this->flushHeaders();

        return $this->actingAs($admin)->post(
            route('v2.admin.publishing.signee.sign', $signeeId),
            array_merge(
                ['reason' => 'Songwriter posted a wet-ink copy; scan held on file.'],
                $data,
                $file ? ['signature' => $file] : [],
            ),
        );
    }

    /* ------------------------------------------------------------------ */

    public function test_staff_record_a_signature_and_it_is_attributed(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);
        $publishing = $this->pendingRequest($user);
        $signee = $publishing->signees()->where('email', 'co@example.com')->sole();

        $admin = $this->admin();
        $this->sign($admin, $signee->id)->assertSessionHasNoErrors();

        $signee->refresh();
        $this->assertSame('accepted', $signee->status);
        $this->assertSame($admin->id, (int) $signee->signed_by_user_id);
        $this->assertStringContainsString('wet-ink copy', $signee->signed_on_behalf_reason);
    }

    public function test_a_history_entry_names_the_songwriter_and_the_reason(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);
        $publishing = $this->pendingRequest($user);
        $signee = $publishing->signees()->where('email', 'co@example.com')->sole();

        $admin = $this->admin();
        $this->sign($admin, $signee->id)->assertSessionHasNoErrors();

        $history = PublishingHistory::where('action', 'adminSignOnBehalf')->sole();

        $this->assertSame($admin->id, (int) $history->user_id);
        $this->assertStringContainsString('Co Writer', $history->message);
        $this->assertStringContainsString('wet-ink copy', $history->message);
    }

    public function test_the_round_completes_when_the_last_signee_is_recorded(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);
        $publishing = $this->pendingRequest($user);
        $signee = $publishing->signees()->where('email', 'co@example.com')->sole();

        $this->sign($this->admin(), $signee->id)->assertSessionHasNoErrors();

        $publishing->refresh();
        $this->assertSame('completed', $publishing->currentRound->status);
        $this->assertSame('review', $publishing->status);
    }

    /** Sets the current round's due date in the past and returns the pending signee. */
    private function overdueSignee(User $user): \App\V2\Domains\Publishing\Models\Signee
    {
        $publishing = $this->pendingRequest($user);
        $publishing->currentRound->forceFill(['due_date' => now()->subWeek()->toDateString()])->save();

        return $publishing->signees()->where('email', 'co@example.com')->sole();
    }

    public function test_a_guest_cannot_sign_an_overdue_round(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);
        $signee = $this->overdueSignee($user);

        $this->expectException(\App\Exceptions\Publishing\InvalidApprovalStatusException::class);

        app(SigningService::class)->approve($signee, true);
    }

    public function test_staff_can_sign_an_overdue_round(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);
        $signee = $this->overdueSignee($user);

        // Recovering a round that lapsed before a songwriter got to it is the
        // main case this exists for, so the actor path skips the due-date check.
        $this->sign($this->admin(), $signee->id)->assertSessionHasNoErrors();

        $this->assertSame('accepted', $signee->fresh()->status);
    }

    public function test_the_reason_is_required(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);
        $publishing = $this->pendingRequest($user);
        $signee = $publishing->signees()->where('email', 'co@example.com')->sole();

        $this->sign($this->admin(), $signee->id, ['reason' => 'short'])
            ->assertSessionHasErrors('reason');

        $this->assertSame('pending', $signee->fresh()->status);
    }

    public function test_an_uploaded_signature_is_attached_to_the_signee(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);
        $publishing = $this->pendingRequest($user);
        $signee = $publishing->signees()->where('email', 'co@example.com')->sole();

        // The acceptance is recorded before the file is stored, so this proves
        // the second half still runs and lands on the right owner.
        $this->sign($this->admin(), $signee->id, [], UploadedFile::fake()->image('wet-ink.png'))
            ->assertSessionHasNoErrors();

        $signee->refresh();
        $this->assertSame('accepted', $signee->status);
        $this->assertNotNull($signee->signature);
        $this->assertSame('signature', $signee->signature->type);
    }

    public function test_the_signature_file_is_optional(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);
        $publishing = $this->pendingRequest($user);
        $signee = $publishing->signees()->where('email', 'co@example.com')->sole();

        // Written consent held offline is a legitimate record; the reason carries it.
        $this->sign($this->admin(), $signee->id)->assertSessionHasNoErrors();

        $signee->refresh();
        $this->assertSame('accepted', $signee->status);
        $this->assertNull($signee->signature);
    }

    public function test_a_user_without_the_permission_is_refused(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);
        $publishing = $this->pendingRequest($user);
        $signee = $publishing->signees()->where('email', 'co@example.com')->sole();

        $this->sign($this->admin(['view-publishing', 'manage-publishing-status']), $signee->id)
            ->assertForbidden();

        $this->assertSame('pending', $signee->fresh()->status);
    }

    public function test_the_attribution_survives_into_the_establishment_roster(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);
        $publishing = $this->pendingRequest($user);
        $signee = $publishing->signees()->where('email', 'co@example.com')->sole();

        $admin = $this->admin(['view-publishing', 'sign-publishing-on-behalf', 'manage-publishing-status']);
        $this->sign($admin, $signee->id)->assertSessionHasNoErrors();

        $this->actingAs($admin)
            ->put(...$this->completion($publishing->id))
            ->assertSessionHasNoErrors();

        $roster = SplitSheetEstablishment::original()->sole()->roster;
        $entry = collect($roster)->firstWhere('email', 'co@example.com');

        // The signee row can be deleted with the request; this table is what
        // outlives it, so the attribution has to travel here too.
        $this->assertSame($admin->id, (int) $entry['signed_by_user_id']);
        $this->assertStringContainsString('wet-ink copy', $entry['signed_on_behalf_reason']);
    }

    public function test_the_customer_page_offers_no_sign_on_behalf_control(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);
        $publishing = $this->pendingRequest($user);

        $this->flushHeaders();

        // allowSignOnBehalf defaults to false. The old signing-page link was gated
        // on the viewer's permission rather than the route, so staff saw a staff
        // control on their own customer page.
        $signee = $publishing->signees()->where('email', 'co@example.com')->sole();

        $this->actingAs($user)
            ->get(route('v2.publishing.show', $publishing->id))
            ->assertOk()
            ->assertDontSee('Record signature on behalf')
            ->assertDontSee(route('v2.admin.publishing.signee.sign', $signee->id), false);
    }
}
