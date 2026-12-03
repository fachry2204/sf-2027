<?php

namespace Tests\Feature\V2;

use App\Models\Access\Permission;
use App\Models\Access\Role;
use App\Models\User\Profile;
use App\Models\User\User;
use App\V2\Domains\Publishing\Models\Member;
use App\V2\Domains\Publishing\Models\Publishing;
use App\V2\Domains\Publishing\Models\PublishingHistory;
use App\V2\Domains\Publishing\Models\SplitSheet;
use App\V2\Domains\Publishing\Models\SplitSheetEstablishment;
use App\V2\Domains\Publishing\Notifications\SplitSheetAmended;
use App\V2\Domains\Publishing\Notifications\SplitSheetRemoved;
use App\V2\Domains\Publishing\Services\RosterChangeNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\TestCase;

/**
 * Who hears about an amendment, and who does not.
 *
 * The sheet decides who gets paid. Until now it could be rewritten without the
 * people it binds ever learning of it; the audit trail recorded the change but
 * reached nobody outside the office. DI-3 point 3.
 */
class SplitSheetAmendmentNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('_genres')->insert(['id' => 1, 'name' => 'Pop', 'is_active' => 1]);
        Notification::fake();
    }

    /* ---- fixtures ------------------------------------------------------ */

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

    private function admin(array $slugs = ['view-publishing', 'edit-publishing']): User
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

    /** @param  array<int, array{0:string,1:?string,2:float|int}>  $members */
    private function sheet(int $profileId, array $members, string $state = 'established'): SplitSheet
    {
        $sheet = SplitSheet::create([
            'profileid' => $profileId,
            'title' => 'Senja di Jakarta',
            'internal_number' => 'SS-'.str_pad((string) random_int(1, 999999), 6, '0', STR_PAD_LEFT),
            'state' => $state,
        ]);

        foreach ($members as [$name, $email, $share]) {
            Member::create([
                'split_sheet_id' => $sheet->id, 'name' => $name,
                'role' => 'author', 'share' => $share, 'email' => $email,
            ]);
        }

        return $sheet->load('members');
    }

    private function threeWriters(int $profileId, string $state = 'established'): SplitSheet
    {
        return $this->sheet($profileId, [
            ['Ayu', 'ayu@example.com', 50],
            ['Bima', 'bima@example.com', 30],
            ['Citra', 'citra@example.com', 20],
        ], $state);
    }

    /** @return array<int, array<string, mixed>> */
    private function roster(array $rows): array
    {
        return array_map(fn ($r) => [
            'name' => $r[0], 'email' => $r[1], 'role' => 'author', 'share' => $r[2],
        ], $rows);
    }

    private function corrected(): array
    {
        return $this->roster([
            ['Ayu', 'ayu@example.com', 50],
            ['Bima', 'bima@example.com', 25],
            ['Citra', 'citra@example.com', 25],
        ]);
    }

    private function amend(User $admin, SplitSheet $sheet, int $profileId, array $overrides = [])
    {
        return $this->actingAs($admin)->putJson(
            "/v2/session/admin/publishing/split-sheets/{$sheet->id}",
            array_merge([
                'profileid' => $profileId,
                'reason' => 'Correction per the email from Ayu on 29 September.',
                'members' => $this->corrected(),
            ], $overrides),
        );
    }

    private function request(SplitSheet $sheet, int $profileId, string $title = 'Senja di Jakarta'): Publishing
    {
        return Publishing::create([
            'profileid' => $profileId,
            'split_sheet_id' => $sheet->id,
            'title' => $title,
            'language' => 'id',
            'status' => 'completed',
            'source' => 'manual_entry',
        ]);
    }

    /**
     * The addresses that actually received this notification.
     *
     * AnonymousNotifiable::getKey() returns NULL, so the fake files every
     * on-demand recipient under one key: assertSentTo((new AnonymousNotifiable)
     * ->route('mail', 'a@x'), Foo::class) passes when Foo went to b@x and never
     * to a@x. Every assertion about WHO was told has to read the routes off the
     * recorded notifiable instead.
     *
     * @return array<int, string>
     */
    private function mailedTo(string $notification): array
    {
        $seen = [];

        Notification::sent(
            new AnonymousNotifiable,
            $notification,
            function ($sent, $channels, $notifiable) use (&$seen) {
                $seen[] = $notifiable->routes['mail'] ?? null;

                return true;
            },
        );

        return array_values(array_filter($seen));
    }

    /* ---- the amendment reaches the people it binds --------------------- */

    public function test_every_member_of_an_established_sheet_is_told(): void
    {
        $profile = $this->createProfile(User::factory()->create());
        $sheet = $this->threeWriters($profile->id);

        $this->amend($this->admin(), $sheet, $profile->id)->assertOk();

        $told = $this->mailedTo(SplitSheetAmended::class);
        $this->assertContains('ayu@example.com', $told);
        $this->assertContains('bima@example.com', $told);
        $this->assertContains('citra@example.com', $told);
    }

    /** A registered songwriter is notified as the User, so the notice also reaches their bell. */
    public function test_a_songwriter_with_an_account_is_notified_as_a_user(): void
    {
        $profile = $this->createProfile(User::factory()->create());
        $bima = User::factory()->create(['email' => 'bima@example.com']);
        $sheet = $this->threeWriters($profile->id);

        $this->amend($this->admin(), $sheet, $profile->id)->assertOk();

        Notification::assertSentTo($bima, SplitSheetAmended::class);
        // ...and not twice, once as a guest and once as an account.
        $this->assertNotContains('bima@example.com', $this->mailedTo(SplitSheetAmended::class));
    }

    public function test_a_dropped_member_is_told_they_are_off_the_sheet(): void
    {
        $profile = $this->createProfile(User::factory()->create());
        $sheet = $this->threeWriters($profile->id);

        $this->amend($this->admin(), $sheet, $profile->id, [
            'members' => $this->roster([
                ['Ayu', 'ayu@example.com', 60],
                ['Bima', 'bima@example.com', 40],
            ]),
        ])->assertOk();

        $this->assertContains('citra@example.com', $this->mailedTo(SplitSheetRemoved::class));
        $this->assertNotContains('citra@example.com', $this->mailedTo(SplitSheetAmended::class));
    }

    public function test_the_owner_of_an_affected_request_is_told_even_when_not_a_songwriter(): void
    {
        $owner = User::factory()->create(['email' => 'label@example.com']);
        $profile = $this->createProfile($owner);
        $sheet = $this->threeWriters($profile->id);
        $this->request($sheet, $profile->id);

        $this->amend($this->admin(), $sheet, $profile->id)->assertOk();

        Notification::assertSentTo($owner, SplitSheetAmended::class);
    }

    /** An owner who is also a songwriter gets one message, not two. */
    public function test_an_owner_who_is_also_a_songwriter_is_told_once(): void
    {
        $owner = User::factory()->create(['email' => 'ayu@example.com']);
        $profile = $this->createProfile($owner);
        $sheet = $this->threeWriters($profile->id);
        $this->request($sheet, $profile->id);

        $this->amend($this->admin(), $sheet, $profile->id)->assertOk();

        Notification::assertSentToTimes($owner, SplitSheetAmended::class, 1);
    }

    /* ---- and does not reach anyone it should not ----------------------- */

    /**
     * A ready sheet is still being formed. Nobody has agreed to anything, so
     * there is nothing to diverge from and nobody to tell — the same condition
     * that decides whether a kind:amended evidence row is written.
     */
    public function test_amending_a_ready_sheet_tells_nobody(): void
    {
        $profile = $this->createProfile(User::factory()->create());
        $sheet = $this->threeWriters($profile->id, 'ready');

        $this->amend($this->admin(), $sheet, $profile->id)->assertOk();

        Notification::assertNothingSent();
    }

    public function test_an_unchanged_roster_tells_nobody(): void
    {
        $profile = $this->createProfile(User::factory()->create());
        $sheet = $this->threeWriters($profile->id);

        $this->amend($this->admin(), $sheet, $profile->id, [
            'members' => $this->roster([
                ['Ayu', 'ayu@example.com', 50],
                ['Bima', 'bima@example.com', 30],
                ['Citra', 'citra@example.com', 20],
            ]),
        ])->assertOk();

        Notification::assertNothingSent();
    }

    /** Proves dispatch happens after the commit: a refused amendment announces nothing. */
    public function test_a_refused_amendment_tells_nobody(): void
    {
        $profile = $this->createProfile(User::factory()->create());
        $other = $this->createProfile(User::factory()->create());
        $sheet = $this->threeWriters($profile->id);

        // Wrong customer: the service refuses with a field error.
        $this->amend($this->admin(), $sheet, $other->id)->assertStatus(422);

        Notification::assertNothingSent();
    }

    public function test_a_member_with_no_email_is_skipped_and_counted(): void
    {
        $profile = $this->createProfile(User::factory()->create());
        $sheet = $this->sheet($profile->id, [
            ['Ayu', 'ayu@example.com', 50],
            ['Legacy', null, 50],
        ]);

        // The legacy member disappears — they were never addressable.
        $body = $this->amend($this->admin(), $sheet, $profile->id, [
            'members' => $this->roster([['Ayu', 'ayu@example.com', 100]]),
        ])->assertOk()->json();

        $this->assertSame(1, $body['notified']['skipped']);
        $this->assertContains('ayu@example.com', $this->mailedTo(SplitSheetAmended::class));
    }

    /* ---- what the trail and the response say --------------------------- */

    public function test_each_person_is_told_once_however_many_requests_share_the_sheet(): void
    {
        $profile = $this->createProfile(User::factory()->create(['email' => 'label@example.com']));
        $sheet = $this->threeWriters($profile->id);
        $this->request($sheet, $profile->id, 'Senja di Jakarta');
        $this->request($sheet, $profile->id, 'Pagi di Bandung');

        $this->amend($this->admin(), $sheet, $profile->id)->assertOk();

        $told = $this->mailedTo(SplitSheetAmended::class);
        $this->assertSame(1, count(array_filter($told, fn ($e) => $e === 'ayu@example.com')));
    }

    public function test_the_history_records_how_many_were_queued(): void
    {
        $profile = $this->createProfile(User::factory()->create());
        $sheet = $this->threeWriters($profile->id);
        $publishing = $this->request($sheet, $profile->id);

        $this->amend($this->admin(), $sheet, $profile->id)->assertOk();

        $message = PublishingHistory::where('publishing_id', $publishing->id)
            ->where('action', 'adminAmendSplitSheet')->value('message');

        $this->assertStringContainsString('Notifications:', $message);
        $this->assertStringContainsString('3 songwriter(s)', $message);
        // "queued", never "sent": nothing has been delivered at this point.
        $this->assertStringContainsString('queued', $message);
    }

    public function test_the_response_reports_the_counts_flat(): void
    {
        $profile = $this->createProfile(User::factory()->create());
        $sheet = $this->threeWriters($profile->id);

        $body = $this->amend($this->admin(), $sheet, $profile->id)->assertOk()->json();

        // jsonSuccess() merges flat — not under a 'data' key.
        $this->assertArrayNotHasKey('data', $body);
        $this->assertSame(3, $body['notified']['songwriters']);
        $this->assertSame(0, $body['notified']['skipped']);
    }

    /**
     * A delivery failure must NOT be reported as a failed amendment.
     *
     * The write is already committed by the time anything is sent. Reporting it
     * as a failure sends the admin round again, and the second pass writes a
     * second kind:amended row plus a duplicate history line on every affected
     * request.
     */
    public function test_a_delivery_failure_does_not_fail_the_amendment(): void
    {
        $profile = $this->createProfile(User::factory()->create());
        $sheet = $this->threeWriters($profile->id);

        // once(), not a bare shouldReceive(): without a cardinality the mock is
        // satisfied by never being called at all, and the test would pass while
        // proving nothing.
        $this->partialMock(RosterChangeNotifier::class, function ($mock) {
            $mock->shouldReceive('dispatch')
                ->once()
                ->andThrow(new RuntimeException('queue is down'));
        });

        $this->amend($this->admin(), $sheet, $profile->id)->assertOk();

        $this->assertSame(25.0, (float) $sheet->fresh()->members->firstWhere('name', 'Bima')->share);
        $this->assertSame(1, SplitSheetEstablishment::amendment()->count());
    }

    /**
     * Two rows for one person would collapse in the diff — it keys on the email
     * — and the notice would print a roster with a payee missing from it, a
     * split that does not add up, mailed to everyone it binds. The customer path
     * has refused this for as long as it has existed; this one did not.
     */
    public function test_the_same_person_cannot_be_listed_twice(): void
    {
        $profile = $this->createProfile(User::factory()->create());
        $sheet = $this->threeWriters($profile->id);

        $this->amend($this->admin(), $sheet, $profile->id, [
            'members' => $this->roster([
                ['Ayu', 'ayu@example.com', 50],
                ['Ayu (PT Nada)', 'ayu@example.com', 50],
            ]),
        ])->assertStatus(422)->assertJsonValidationErrors([
            // Dotted keys: a FormRequest failure is handled before the
            // controller, so it does not pass through jsonValidationError().
            'members.0.email' => 'Each songwriter email can be listed only once.',
            'members.1.email' => 'Each songwriter email can be listed only once.',
        ]);

        Notification::assertNothingSent();
    }

    /** A save that moves nothing is not an amendment and must not leave evidence of one. */
    public function test_an_unchanged_roster_writes_no_evidence_row(): void
    {
        $profile = $this->createProfile(User::factory()->create());
        $sheet = $this->threeWriters($profile->id);

        $this->amend($this->admin(), $sheet, $profile->id, [
            'members' => $this->roster([
                ['Ayu', 'ayu@example.com', 50],
                ['Bima', 'bima@example.com', 30],
                ['Citra', 'citra@example.com', 20],
            ]),
        ])->assertOk()->assertJsonPath('establishmentId', null);

        $this->assertSame(0, SplitSheetEstablishment::amendment()->count());
    }

    /**
     * Staff may amend a sheet a co-writer merely belongs to, so the screens that
     * describe it must not refuse. They used to: usage() and the recipient
     * preview demanded strict ownership while amend() allowed membership.
     */
    public function test_a_sheet_the_customer_is_a_member_of_can_be_described_and_amended(): void
    {
        $owner = $this->createProfile(User::factory()->create(['email' => 'owner@example.com']));
        // The co-writer owns no sheet; they are named on this one.
        $coWriter = $this->createProfile(User::factory()->create(['email' => 'bima@example.com']));
        $sheet = $this->threeWriters($owner->id);

        $admin = $this->admin();

        $this->actingAs($admin)
            ->getJson("/v2/session/admin/publishing/split-sheets/{$sheet->id}/usage?profileid={$coWriter->id}")
            ->assertOk()
            // The panel's "belongs to another customer" warning needs this to
            // differ from the profile being worked on. It never could before.
            ->assertJsonPath('data.profileid', $owner->id);

        $this->preview($admin, $sheet, $coWriter->id)->assertOk();
        $this->amend($admin, $sheet, $coWriter->id)->assertOk();
    }

    /* ---- what the notices actually say --------------------------------- */

    public function test_the_amendment_mail_states_the_new_roster_and_the_reason(): void
    {
        $notification = new SplitSheetAmended(
            ['Senja di Jakarta'],
            [
                ['name' => 'Ayu Lestari', 'email' => 'ayu@example.com', 'role' => 'author', 'share' => 50.0],
                ['name' => 'Bima', 'email' => 'bima@example.com', 'role' => 'composer', 'share' => 50.0],
            ],
            'Correction per the email from Ayu.',
            null,
        );

        $mail = $notification->toMail(new AnonymousNotifiable);
        $lines = array_map('strval', $mail->introLines);

        $this->assertStringContainsString('"Senja di Jakarta"', $lines[0]);
        $this->assertContains('• Ayu Lestari — Lyricist (author) — 50%', $lines);
        $this->assertContains('• Bima — Composer (melody) — 50%', $lines);
        $this->assertContains('Reason given: Correction per the email from Ayu.', $lines);
        // No link to offer: an established sheet's members have no page here.
        $this->assertNull($mail->actionUrl);
    }

    public function test_a_link_less_notice_omits_the_route_rather_than_carrying_a_null(): void
    {
        $withoutLink = new SplitSheetAmended(['Senja di Jakarta'], [], null);
        $withLink = new SplitSheetAmended(['Senja di Jakarta'], [], null, ['name' => 'v2.publishing.show', 'id' => 7]);

        // The topbar reads data['route'] with isset(); a null would break the link.
        $this->assertArrayNotHasKey('route', $withoutLink->toDatabase(new AnonymousNotifiable));
        $this->assertSame(
            ['name' => 'v2.publishing.show', 'id' => 7],
            $withLink->toDatabase(new AnonymousNotifiable)['route'],
        );
    }

    /** Someone taken off the sheet is not shown the split they are no longer part of. */
    public function test_the_removal_mail_carries_no_roster(): void
    {
        $mail = (new SplitSheetRemoved(['Senja di Jakarta'], 'Listed in error.'))
            ->toMail(new AnonymousNotifiable);

        $lines = array_map('strval', $mail->introLines);

        $this->assertStringContainsString('removed from the split sheet', $lines[0]);
        $this->assertContains('Reason given: Listed in error.', $lines);
        $this->assertSame([], array_filter($lines, fn ($l) => str_starts_with($l, '•')));
    }

    /* ---- the dry run behind the confirmation step ---------------------- */

    private function preview(User $admin, SplitSheet $sheet, int $profileId, array $overrides = [])
    {
        return $this->actingAs($admin)->postJson(
            "/v2/session/admin/publishing/split-sheets/{$sheet->id}/recipients",
            array_merge([
                'profileid' => $profileId,
                'reason' => 'Correction per the email from Ayu on 29 September.',
                'members' => $this->corrected(),
            ], $overrides),
        );
    }

    public function test_the_preview_counts_what_the_save_would_send(): void
    {
        $profile = $this->createProfile(User::factory()->create());
        $sheet = $this->threeWriters($profile->id);

        $preview = $this->preview($this->admin(), $sheet, $profile->id)->assertOk()->json();
        $saved = $this->amend($this->admin(), $sheet, $profile->id)->assertOk()->json();

        $this->assertSame('ok', $preview['state']);
        $this->assertSame($saved['notified']['songwriters'], $preview['songwriters']);
        $this->assertSame($saved['notified']['owners'], $preview['owners']);
    }

    public function test_the_preview_writes_nothing(): void
    {
        $profile = $this->createProfile(User::factory()->create());
        $sheet = $this->threeWriters($profile->id);

        $this->preview($this->admin(), $sheet, $profile->id)->assertOk();

        $this->assertSame(30.0, (float) $sheet->fresh()->members->firstWhere('name', 'Bima')->share);
        $this->assertSame(0, SplitSheetEstablishment::count());
        Notification::assertNothingSent();
    }

    public function test_the_preview_says_why_a_zero_is_zero(): void
    {
        $profile = $this->createProfile(User::factory()->create());

        $ready = $this->preview($this->admin(), $this->threeWriters($profile->id, 'ready'), $profile->id)
            ->assertOk()->json();
        $this->assertSame('not_established', $ready['state']);
        $this->assertSame(0, $ready['songwriters']);

        $unchanged = $this->preview($this->admin(), $this->threeWriters($profile->id), $profile->id, [
            'members' => $this->roster([
                ['Ayu', 'ayu@example.com', 50],
                ['Bima', 'bima@example.com', 30],
                ['Citra', 'citra@example.com', 20],
            ]),
        ])->assertOk()->json();
        $this->assertSame('unchanged', $unchanged['state']);
    }

    /** The reason is not required to see who a change reaches. */
    public function test_the_preview_accepts_a_short_reason(): void
    {
        $profile = $this->createProfile(User::factory()->create());
        $sheet = $this->threeWriters($profile->id);

        $this->preview($this->admin(), $sheet, $profile->id, ['reason' => 'wip'])->assertOk();
    }

    public function test_the_preview_refuses_another_customers_sheet(): void
    {
        $profile = $this->createProfile(User::factory()->create());
        $other = $this->createProfile(User::factory()->create());
        $sheet = $this->threeWriters($profile->id);

        $this->preview($this->admin(), $sheet, $other->id)->assertStatus(403);
    }

    public function test_the_preview_needs_edit_publishing(): void
    {
        $profile = $this->createProfile(User::factory()->create());
        $sheet = $this->threeWriters($profile->id);

        $this->preview($this->admin(['view-publishing']), $sheet, $profile->id)->assertStatus(403);
    }
}
