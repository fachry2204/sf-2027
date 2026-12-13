<?php

namespace Tests\Feature\V2;

use App\Models\Access\Permission;
use App\Models\Access\Role;
use App\Models\User\User;
use App\V2\Domains\Publishing\Models\Publishing;
use App\V2\Domains\Publishing\Models\PublishingHistory;
use App\V2\Domains\Publishing\Notifications\CustomerApproved;
use App\V2\Domains\Publishing\Services\SigningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Admin-only review stages: review/null -> process_upload -> uploading ->
 * completed, with uploading -> process_upload as the way back. The customer
 * sees "Under Review" throughout and never the stage or the code.
 */
class PublishingReviewStageTest extends TestCase
{
    use RefreshDatabase;

    private int $isrcSeq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('_genres')->insert(['id' => 1, 'name' => 'Pop', 'is_active' => 1]);
    }

    private function createProfile(User $user): \App\Models\User\Profile
    {
        $profile = new \App\Models\User\Profile([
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

    private function actingAsAdmin(array $slugs = ['view-publishing', 'manage-publishing-status'])
    {
        $admin = User::factory()->create();
        $role = Role::create(['name' => 'Admin', 'description' => 'Admin']);
        foreach ($slugs as $slug) {
            $permission = Permission::firstOrCreate(['slug' => $slug], ['name' => $slug, 'description' => '', 'category' => 'test']);
            $role->permissions()->attach($permission->id);
        }
        $admin->roles()->attach($role->id);

        $this->flushHeaders();

        return $this->actingAs($admin);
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

    /** Submitted and fully signed by $user: the request is under review, stage null. */
    private function reviewRequest(User $user): Publishing
    {
        $this->actingAsUser($user);
        $id = $this->postJson('/v2/session/publishing', $this->payload($user))->assertStatus(200)->json('id');

        $publishing = Publishing::findOrFail($id);
        app(SigningService::class)->approve($publishing->signees()->where('email', 'co@example.com')->sole(), true);

        return $publishing->refresh();
    }

    private function owner(): array
    {
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $profile = $this->createProfile($user);

        return [$user, $profile];
    }

    private function step(string $name, Publishing $publishing, array $data = [], ?array $slugs = null)
    {
        $admin = $slugs === null ? $this->actingAsAdmin() : $this->actingAsAdmin($slugs);

        return $admin->put(route("v2.admin.publishing.{$name}", $publishing->id), $data);
    }

    private function toUploading(Publishing $publishing): void
    {
        $this->step('process_upload', $publishing)->assertSessionHasNoErrors();
        $this->step('start_uploading', $publishing)->assertSessionHasNoErrors();
    }

    public function test_full_flow_completes_and_records_every_step(): void
    {
        Notification::fake();
        [$user, $profile] = $this->owner();
        $publishing = $this->reviewRequest($user);
        $this->assertNull($publishing->review_stage);

        $this->step('process_upload', $publishing)->assertSessionHasNoErrors();
        $this->assertSame('process_upload', $publishing->refresh()->review_stage);
        $this->assertSame('review', $publishing->status);

        $this->step('start_uploading', $publishing)->assertSessionHasNoErrors();
        $this->assertSame('uploading', $publishing->refresh()->review_stage);
        $this->assertSame('review', $publishing->status);

        $this->step('complete', $publishing, ['publisher_code' => 'PUB-123'])->assertSessionHasNoErrors();
        $publishing->refresh();
        $this->assertSame('completed', $publishing->status);
        $this->assertSame('PUB-123', $publishing->publisher_code);
        $this->assertNull($publishing->review_stage);
        $this->assertNotNull($publishing->split_sheet_id);

        $actions = PublishingHistory::where('publishing_id', $publishing->id)->pluck('message', 'action');
        $this->assertSame('Upload processing started by admin', $actions['adminProcessUpload']);
        $this->assertSame('Upload started by admin', $actions['adminStartUploading']);
        $this->assertSame('Publisher code entered by admin: PUB-123', $actions['adminEnterPublisherCode']);
        $this->assertSame('Request approved by admin', $actions['adminApprove']);

        Notification::assertSentTo($profile, CustomerApproved::class);
    }

    public function test_admin_only_steps_send_no_notifications(): void
    {
        [$user] = $this->owner();
        $publishing = $this->reviewRequest($user);

        Notification::fake();
        $this->toUploading($publishing);
        $this->step('back_to_process_upload', $publishing)->assertSessionHasNoErrors();

        Notification::assertNothingSent();
    }

    public function test_each_step_is_refused_at_the_wrong_stage(): void
    {
        Notification::fake();
        [$user] = $this->owner();
        $publishing = $this->reviewRequest($user);

        // stage null: only process upload is allowed.
        $this->step('start_uploading', $publishing)->assertSessionHasErrors('status');
        $this->step('back_to_process_upload', $publishing)->assertSessionHasErrors('status');
        $this->step('complete', $publishing, ['publisher_code' => 'X'])->assertSessionHasErrors('status');

        // process_upload: processing again, going back and completing are refused.
        $this->step('process_upload', $publishing)->assertSessionHasNoErrors();
        $this->step('process_upload', $publishing)->assertSessionHasErrors('status');
        $this->step('back_to_process_upload', $publishing)->assertSessionHasErrors('status');
        $this->step('complete', $publishing, ['publisher_code' => 'X'])->assertSessionHasErrors('status');

        // uploading: start uploading again is refused.
        $this->step('start_uploading', $publishing)->assertSessionHasNoErrors();
        $this->step('start_uploading', $publishing)->assertSessionHasErrors('status');

        $this->assertSame('review', $publishing->refresh()->status);
        $this->assertSame('uploading', $publishing->review_stage);
    }

    public function test_a_request_not_under_review_cannot_process_upload(): void
    {
        Notification::fake();
        [$user] = $this->owner();
        $this->actingAsUser($user);
        $id = $this->postJson('/v2/session/publishing', $this->payload($user))->assertStatus(200)->json('id');
        $pending = Publishing::findOrFail($id);
        $this->assertSame('pending', $pending->status);

        $this->step('process_upload', $pending)->assertSessionHasErrors('status');
        $this->assertNull($pending->refresh()->review_stage);
    }

    public function test_back_to_process_upload_then_forward_again(): void
    {
        Notification::fake();
        [$user] = $this->owner();
        $publishing = $this->reviewRequest($user);
        $this->toUploading($publishing);

        $this->step('back_to_process_upload', $publishing)->assertSessionHasNoErrors();
        $this->assertSame('process_upload', $publishing->refresh()->review_stage);

        $this->step('start_uploading', $publishing)->assertSessionHasNoErrors();
        $this->assertSame('uploading', $publishing->refresh()->review_stage);
        $this->assertSame(
            'Returned to process upload by admin',
            PublishingHistory::where('publishing_id', $publishing->id)->where('action', 'adminBackToProcessUpload')->value('message'),
        );
    }

    public function test_complete_requires_a_code(): void
    {
        Notification::fake();
        [$user, $profile] = $this->owner();
        $publishing = $this->reviewRequest($user);
        $this->toUploading($publishing);

        $this->step('complete', $publishing, ['publisher_code' => ''])->assertSessionHasErrors('publisher_code');
        $this->step('complete', $publishing, ['publisher_code' => str_repeat('x', 256)])->assertSessionHasErrors('publisher_code');

        $this->assertSame('review', $publishing->refresh()->status);
        Notification::assertNotSentTo($profile, CustomerApproved::class);
    }

    public function test_review_cannot_become_completed_without_a_code_by_any_path(): void
    {
        Notification::fake();
        [$user] = $this->owner();
        $publishing = $this->reviewRequest($user);

        try {
            $publishing->forceFill(['status' => 'completed'])->save();
            $this->fail('A review request was completed without a publisher code.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('publisher_code', $e->errors());
        }

        $this->assertSame('review', $publishing->fresh()->status);

        $publishing->refresh()->forceFill(['status' => 'completed', 'publisher_code' => 'PUB-9'])->save();
        $this->assertSame('completed', $publishing->fresh()->status);
    }

    public function test_reject_clears_the_stage_but_keeps_the_code(): void
    {
        Notification::fake();
        [$user] = $this->owner();
        $publishing = $this->reviewRequest($user);
        $this->toUploading($publishing);
        DB::table('publishings')->where('id', $publishing->id)->update(['publisher_code' => 'OLD-1']);

        $this->step('reject', $publishing, ['reason' => 'Wrong split'])->assertSessionHasNoErrors();

        $publishing->refresh();
        $this->assertSame('rejected', $publishing->status);
        $this->assertNull($publishing->review_stage);
        $this->assertSame('OLD-1', $publishing->publisher_code);
    }

    public function test_reentering_review_starts_at_no_stage(): void
    {
        Notification::fake();
        [$user] = $this->owner();
        $this->actingAsUser($user);
        $id = $this->postJson('/v2/session/publishing', $this->payload($user))->assertStatus(200)->json('id');
        // A stale stage left on a pending row must not survive the round completing.
        DB::table('publishings')->where('id', $id)->update(['review_stage' => 'uploading']);

        $publishing = Publishing::findOrFail($id);
        app(SigningService::class)->approve($publishing->signees()->where('email', 'co@example.com')->sole(), true);

        $publishing->refresh();
        $this->assertSame('review', $publishing->status);
        $this->assertNull($publishing->review_stage);
    }

    public function test_customer_never_sees_the_admin_only_stages(): void
    {
        Notification::fake();
        [$user] = $this->owner();
        $publishing = $this->reviewRequest($user);
        $this->toUploading($publishing);
        $this->step('back_to_process_upload', $publishing)->assertSessionHasNoErrors();
        $this->step('start_uploading', $publishing)->assertSessionHasNoErrors();

        // Mid-flow: still "Under Review", no stage, no admin history.
        // The layout's search script lists every status label, so scripts are left out of this check.
        $visible = preg_replace('#<script\b.*?</script>#s', '', $this->actingAsUser($user)->get("/v2/publishing/{$publishing->id}")->getContent());
        $this->assertStringNotContainsString('Uploading', $visible);

        $this->actingAsUser($user)->get("/v2/publishing/{$publishing->id}")
            ->assertOk()
            ->assertSee('Under Review')
            ->assertDontSee('Process Upload')
            ->assertDontSee('Upload processing started by admin')
            ->assertDontSee('Upload started by admin')
            ->assertDontSee('Returned to process upload by admin');

        $this->step('complete', $publishing, ['publisher_code' => 'SECRET-CODE-77'])->assertSessionHasNoErrors();

        $this->actingAsUser($user)->get("/v2/publishing/{$publishing->id}")
            ->assertOk()
            ->assertSee('Request approved by admin')
            ->assertDontSee('SECRET-CODE-77')
            ->assertDontSee('Publisher code entered by admin');

        // Admin sees all of it.
        $this->actingAsAdmin()->get(route('v2.admin.publishing.show', $publishing->id))
            ->assertOk()
            ->assertSee('SECRET-CODE-77')
            ->assertSee('Upload processing started by admin')
            ->assertSee('Publisher code entered by admin: SECRET-CODE-77');
    }

    public function test_new_columns_are_hidden_from_serialization(): void
    {
        Notification::fake();
        [$user] = $this->owner();
        $publishing = $this->reviewRequest($user);
        $this->toUploading($publishing);
        DB::table('publishings')->where('id', $publishing->id)->update(['publisher_code' => 'C-1']);

        $array = Publishing::findOrFail($publishing->id)->toArray();
        $v1 = \App\Models\Publishing\Publishing::findOrFail($publishing->id)->toArray();

        foreach (['review_stage', 'publisher_code'] as $key) {
            $this->assertArrayNotHasKey($key, $array);
            $this->assertArrayNotHasKey($key, $v1);
        }
    }

    public function test_admin_page_shows_the_action_for_the_current_stage(): void
    {
        Notification::fake();
        [$user] = $this->owner();
        $publishing = $this->reviewRequest($user);
        $show = fn () => $this->actingAsAdmin()->get(route('v2.admin.publishing.show', $publishing->id))->assertOk();

        $show()->assertSee(route('v2.admin.publishing.process_upload', $publishing->id), false)
            ->assertDontSee(route('v2.admin.publishing.complete', $publishing->id), false);

        $this->step('process_upload', $publishing);
        $show()->assertSee(route('v2.admin.publishing.start_uploading', $publishing->id), false)
            ->assertDontSee(route('v2.admin.publishing.complete', $publishing->id), false)
            ->assertSee('Process Upload');

        $this->step('start_uploading', $publishing);
        $show()->assertSee(route('v2.admin.publishing.complete', $publishing->id), false)
            ->assertSee(route('v2.admin.publishing.back_to_process_upload', $publishing->id), false)
            ->assertSee('Uploading');
    }

    public function test_listing_filters_by_stage(): void
    {
        Notification::fake();
        [$user] = $this->owner();
        $processing = $this->reviewRequest($user);
        $this->step('process_upload', $processing);
        $uploading = $this->reviewRequest($user);
        $this->toUploading($uploading);
        $plain = $this->reviewRequest($user);

        $query = ['draw' => 1, 'start' => 0, 'length' => 10, 'order' => [['column' => 5, 'dir' => 'desc']]];
        $admin = $this->actingAsAdmin(['view-publishing', 'manage-publishing-status', 'view-releases', 'admin']);
        $ids = fn (string $tab) => array_column(
            $admin->getJson(route('admin.publishing.get_data', $tab).'?'.http_build_query($query))->json('data'),
            'review_stage',
            'id',
        );

        $this->assertSame([$processing->id => 'process_upload'], $ids('process_upload'));
        $this->assertSame([$uploading->id => 'uploading'], $ids('uploading'));
        $this->assertSame([$plain->id], array_keys($ids('review')));
    }

    public function test_stage_routes_require_manage_publishing_status(): void
    {
        Notification::fake();
        [$user] = $this->owner();
        $publishing = $this->reviewRequest($user);

        foreach (['process_upload', 'start_uploading', 'back_to_process_upload', 'complete'] as $name) {
            $this->step($name, $publishing, [], ['view-publishing'])->assertStatus(403);
        }

        $this->assertFalse(Route::has('v2.admin.publishing.approve'));
        $this->assertFalse(Route::has('v2.admin.publishing.sub_publishers'));
    }
}
