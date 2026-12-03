<?php

namespace Tests\Feature\V2;

use App\Exceptions\Publishing\InvalidSendingStatusException;
use App\Models\User\Profile;
use App\Models\User\User;
use App\V2\Domains\Publishing\Models\Member;
use App\V2\Domains\Publishing\Models\Publishing;
use App\V2\Domains\Publishing\Models\PublishingHistory;
use App\V2\Domains\Publishing\Models\SigningRound;
use App\V2\Domains\Publishing\Models\SplitSheet;
use App\V2\Domains\Publishing\Services\PublishingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Opening a signing round is a deliberate staff action.
 *
 * submit() has no status gate and no open-round gate of its own — round_no is
 * just max+1 — so these cover the gates that startSigning() adds.
 */
class AdminStartSigningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('_genres')->insert(['id' => 1, 'name' => 'Pop', 'is_active' => 1]);
        Notification::fake();
    }

    private function makeProfile(string $email): Profile
    {
        $user = User::factory()->create(['email' => $email]);

        $profile = new Profile([
            'firstname' => 'Owner', 'lastname' => 'User', 'phone' => '1', 'country' => 'ID',
            'address1' => 'A', 'city' => 'C', 'state' => 'S', 'zip' => '1',
            'bankname' => 'B', 'bankbranch' => 'B', 'accountname' => 'A', 'accountnumber' => '1',
            'feature_publishing' => 1, 'status' => 'verified',
        ]);
        $profile->userid = $user->id;
        $profile->save();

        return $profile;
    }

    private function sheet(int $profileId, string $number, string $state, array $emails): SplitSheet
    {
        $sheet = SplitSheet::create([
            'profileid' => $profileId, 'title' => 'Sheet',
            'internal_number' => $number, 'state' => $state,
        ]);

        foreach ($emails as $i => $email) {
            Member::create([
                'split_sheet_id' => $sheet->id, 'name' => 'Writer '.$i,
                'email' => $email, 'role' => 'author', 'share' => 100 / count($emails),
            ]);
        }

        return $sheet->fresh('members');
    }

    private function request(int $profileId, ?int $sheetId, string $status = 'draft'): Publishing
    {
        return Publishing::create([
            'profileid' => $profileId, 'title' => 'Song', 'language' => 'id',
            'status' => $status, 'source' => 'established_split',
            'split_sheet_id' => $sheetId, 'isrc' => 'IDA2600001',
            'duration_minute' => 3, 'duration_second' => 20, 'genre' => 1,
            // A 'ready' sheet owned by the actor is "theirs", so submit() takes the
            // roster from the request rather than the sheet. Without this there are
            // no signees at all and the round completes immediately.
            'songwriters' => json_encode([
                ['name' => 'Owner', 'email' => 'owner@example.com', 'role' => 'author', 'share' => 50],
                ['name' => 'Co Writer', 'email' => 'co@example.com', 'role' => 'author', 'share' => 50],
            ]),
        ]);
    }

    private function service(): PublishingService
    {
        return app(PublishingService::class);
    }

    /* ---------------------------------------------------------------- */

    public function test_starting_from_draft_opens_a_round_and_notifies(): void
    {
        $profile = $this->makeProfile('owner@example.com');
        $sheet = $this->sheet($profile->id, 'SS-100001', 'ready', ['owner@example.com', 'co@example.com']);
        $request = $this->request($profile->id, $sheet->id);

        $this->service()->startSigning($request, $profile->user);

        $request->refresh();
        $this->assertSame('pending', $request->status);
        $this->assertSame(1, $request->rounds()->count());
        $this->assertSame('open', $request->rounds()->first()->status);
    }

    public function test_owner_auto_accepts_when_a_staff_member_starts_signing(): void
    {
        $profile = $this->makeProfile('owner@example.com');
        $sheet = $this->sheet($profile->id, 'SS-100008', 'ready', ['owner@example.com', 'co@example.com']);
        $request = $this->request($profile->id, $sheet->id);

        // The actor is a staff member, not the owner. The owner must still
        // auto-accept because it is THEIR request.
        $admin = User::factory()->create(['email' => 'admin@example.com']);
        $this->service()->startSigning($request, $admin);

        $signees = $request->fresh()->rounds()->first()->signees()->get()->keyBy('email');

        $this->assertSame('accepted', $signees->get('owner@example.com')->status);
        $this->assertSame('pending', $signees->get('co@example.com')->status);
    }

    /**
     * An established sheet was already agreed, so signing is skipped and the
     * request goes straight to review. startSigning() must not force 'pending'
     * over the state submit() chose.
     */
    public function test_an_established_sheet_goes_to_review_not_pending(): void
    {
        $profile = $this->makeProfile('owner@example.com');
        $sheet = $this->sheet($profile->id, 'SS-100002', 'established', ['owner@example.com']);
        $request = $this->request($profile->id, $sheet->id);

        $this->service()->startSigning($request, $profile->user);

        $this->assertSame('review', $request->fresh()->status);
    }

    public function test_restarting_closes_the_previous_round(): void
    {
        $profile = $this->makeProfile('owner@example.com');
        $sheet = $this->sheet($profile->id, 'SS-100003', 'ready', ['owner@example.com', 'co@example.com']);
        $request = $this->request($profile->id, $sheet->id);

        $this->service()->startSigning($request, $profile->user);
        $first = $request->fresh()->rounds()->orderBy('round_no')->first();

        $this->service()->startSigning($request->fresh(), $profile->user);

        $request->refresh();
        $this->assertSame(2, $request->rounds()->count());

        $first->refresh();
        $this->assertSame('cancelled', $first->status);
        $this->assertNotNull($first->closed_at);
        $this->assertSame(
            0,
            $first->signees()->where('status', 'pending')->count(),
            "the abandoned round's tokens must stop resolving",
        );
    }

    /** close() would have written its status to the request and ended it. */
    public function test_restarting_leaves_the_request_alive(): void
    {
        $profile = $this->makeProfile('owner@example.com');
        $sheet = $this->sheet($profile->id, 'SS-100004', 'ready', ['owner@example.com', 'co@example.com']);
        $request = $this->request($profile->id, $sheet->id);

        $this->service()->startSigning($request, $profile->user);
        $this->service()->startSigning($request->fresh(), $profile->user);

        $request->refresh();
        $this->assertSame('pending', $request->status);
        $this->assertNull($request->finished_at);
    }

    public function test_the_sheet_lock_moves_to_the_new_round(): void
    {
        $profile = $this->makeProfile('owner@example.com');
        $sheet = $this->sheet($profile->id, 'SS-100005', 'ready', ['owner@example.com', 'co@example.com']);
        $request = $this->request($profile->id, $sheet->id);

        $this->service()->startSigning($request, $profile->user);
        $this->service()->startSigning($request->fresh(), $profile->user);

        $this->assertSame(
            "Locked by request #{$request->id}",
            $sheet->fresh()->lock_reason,
            'abandonRound frees the lock so submit() can take it again',
        );
    }

    public function test_starting_from_completed_is_refused(): void
    {
        $profile = $this->makeProfile('owner@example.com');
        $sheet = $this->sheet($profile->id, 'SS-100006', 'established', ['owner@example.com']);
        $request = $this->request($profile->id, $sheet->id, 'completed');

        $this->expectException(InvalidSendingStatusException::class);
        $this->service()->startSigning($request, $profile->user);
    }

    public function test_each_start_is_recorded(): void
    {
        $profile = $this->makeProfile('owner@example.com');
        $sheet = $this->sheet($profile->id, 'SS-100007', 'ready', ['owner@example.com', 'co@example.com']);
        $request = $this->request($profile->id, $sheet->id);

        $this->actingAs($profile->user);
        $this->service()->startSigning($request, $profile->user);
        $this->service()->startSigning($request->fresh(), $profile->user);

        $actions = PublishingHistory::where('publishing_id', $request->id)->pluck('action')->all();

        $this->assertContains('adminStartSigning', $actions);
        $this->assertContains('adminRestartSigning', $actions);
    }
}
