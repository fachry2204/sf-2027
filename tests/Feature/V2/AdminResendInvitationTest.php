<?php

namespace Tests\Feature\V2;

use App\Models\Access\Permission;
use App\Models\Access\Role;
use App\Models\User\Profile;
use App\Models\User\User;
use App\V2\Domains\Publishing\Models\Publishing;
use App\V2\Domains\Publishing\Notifications\GuestSigning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Staff sending a pending songwriter their signing invitation again.
 *
 * The v1 admin page and the customer's own page both offered this; the v2 admin
 * page did not, so chasing a bounced invitation from the page staff actually
 * work on meant asking the customer to press the button for them.
 *
 * The link is unchanged — the token is the credential and it does not rotate —
 * so this is a reminder, not a new invitation.
 */
class AdminResendInvitationTest extends TestCase
{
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

    private function admin(array $slugs = ['view-publishing', 'manage-publishing-status']): User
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

    /**
     * A submitted request with one signee still pending.
     *
     * The fake is reset afterwards: submitting sends the FIRST invitation, and
     * a test about the second one must not count it.
     */
    private function pendingRequest(User $user): Publishing
    {
        Notification::fake();

        $id = $this->postJson('/v2/session/publishing', $this->payload($user))
            ->assertStatus(200)->json('id');

        Notification::fake();

        return Publishing::findOrFail($id);
    }

    private function resend(User $admin, int $signeeId)
    {
        $this->flushHeaders();

        return $this->actingAs($admin)->post(route('v2.admin.publishing.signee.resend', $signeeId));
    }

    /**
     * Who was mailed, by address.
     *
     * AnonymousNotifiable::getKey() returns null, so NotificationFake files every
     * on-demand recipient under one key and assertNotSentTo() cannot tell them
     * apart. The recorded envelope carries the address; read it from there.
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

    /* ------------------------------------------------------------------ */

    public function test_staff_can_send_a_pending_songwriter_their_invitation_again(): void
    {
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);
        $publishing = $this->pendingRequest($user);
        $signee = $publishing->signees()->where('email', 'co@example.com')->sole();

        $this->resend($this->admin(), $signee->id)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        // Exactly one person, and the one named. Nobody else on the round is
        // re-mailed because one address bounced.
        $this->assertSame(['co@example.com'], $this->mailedTo(GuestSigning::class));
    }

    public function test_a_songwriter_who_has_already_signed_is_not_mailed_again(): void
    {
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);
        $publishing = $this->pendingRequest($user);
        $signee = $publishing->signees()->where('email', 'co@example.com')->sole();
        $signee->forceFill(['status' => 'accepted', 'accepted_at' => now()])->save();

        $this->resend($this->admin(), $signee->id)->assertSessionHasErrors();

        $this->assertSame([], $this->mailedTo(GuestSigning::class));
    }

    public function test_managing_the_status_is_required_to_resend(): void
    {
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);
        $publishing = $this->pendingRequest($user);
        $signee = $publishing->signees()->where('email', 'co@example.com')->sole();

        // view-publishing alone opens the page. It must not mail anyone from it.
        $this->resend($this->admin(['view-publishing']), $signee->id)->assertStatus(403);

        $this->assertSame([], $this->mailedTo(GuestSigning::class));
    }

    /**
     * A GET that sends mail can be fired by a prefetch, a link scanner or a
     * forged cross-site request, so the route refuses one.
     */
    public function test_the_invitation_cannot_be_resent_by_following_a_link(): void
    {
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);
        $publishing = $this->pendingRequest($user);
        $signee = $publishing->signees()->where('email', 'co@example.com')->sole();

        $this->flushHeaders();
        $this->actingAs($this->admin())
            ->get('/v2/admin/publishing/signee/'.$signee->id.'/resend')
            ->assertStatus(405);

        $this->assertSame([], $this->mailedTo(GuestSigning::class));
    }

    public function test_the_admin_page_offers_the_button_for_a_pending_songwriter(): void
    {
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);
        $publishing = $this->pendingRequest($user);
        $signee = $publishing->signees()->where('email', 'co@example.com')->sole();

        $this->flushHeaders();
        $page = $this->actingAs($this->admin())
            ->get(route('v2.admin.publishing.show', $publishing->id))
            ->assertStatus(200);

        $action = route('v2.admin.publishing.signee.resend', $signee->id);

        // A form, not an anchor — the control carries the CSRF token.
        $page->assertSee('<form method="POST" action="'.$action.'"', false);
    }

    public function test_the_button_is_gone_once_the_songwriter_has_signed(): void
    {
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);
        $publishing = $this->pendingRequest($user);
        $signee = $publishing->signees()->where('email', 'co@example.com')->sole();
        $signee->forceFill(['status' => 'accepted', 'accepted_at' => now()])->save();

        $this->flushHeaders();
        $this->actingAs($this->admin())
            ->get(route('v2.admin.publishing.show', $publishing->id))
            ->assertStatus(200)
            ->assertDontSee(route('v2.admin.publishing.signee.resend', $signee->id), false);
    }
}
