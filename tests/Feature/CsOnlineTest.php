<?php

namespace Tests\Feature;

use App\Models\Access\Permission;
use App\Models\Access\Role;
use App\Models\Cs\Conversation;
use App\Models\Cs\Message;
use App\Models\Cs\Template;
use App\Models\User\Profile;
use App\Models\User\User;
use App\Services\CsInbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CsOnlineTest extends TestCase
{
    use RefreshDatabase;

    private string $secret;

    protected function setUp(): void
    {
        parent::setUp();
        $this->secret = CsInbox::regenerateSecret();
        config(['services.whatsapp.url' => null, 'services.whatsapp.number' => '6280000000001']);
    }

    private function admin(string $permission = 'manage-cs'): User
    {
        $user = User::create(['name' => 'Agent', 'email' => uniqid().'@example.test', 'password' => 'secret-pass']);
        $user->forceFill(['email_verified_at' => now()])->save();
        $role = Role::create(['name' => 'R'.uniqid(), 'description' => 'Test']);
        $role->permissions()->attach(Permission::firstOrCreate(['slug' => $permission], ['name' => $permission, 'description' => '', 'category' => 'test'])->id);
        $user->roles()->attach($role);

        return $user;
    }

    private function hook(array $payload, ?string $secret = null)
    {
        return $this->postJson('/webhooks/mpwa/'.($secret ?? $this->secret), $payload);
    }

    public function test_webhook_rejects_wrong_secret_and_needs_no_csrf_or_login(): void
    {
        $this->hook(['from' => '6281234567890', 'message' => 'Halo'], 'wrong')->assertNotFound();
        $this->hook(['from' => '6281234567890', 'message' => 'Halo'])->assertOk()->assertJson(['stored' => true]);
        $this->assertSame(1, Message::count());
    }

    public function test_webhook_stores_message_and_matches_artist_by_phone(): void
    {
        $artist = User::create(['name' => 'Nadia', 'email' => 'nadia@example.test', 'password' => 'x']);
        DB::table('user_profiles')->insert(['userid' => $artist->id, 'firstname' => 'Nadia', 'lastname' => 'Putri', 'phone' => '081234567890', 'address1' => '-', 'zip' => '1', 'country' => 'ID', 'bankname' => '-', 'bankbranch' => '-', 'accountname' => '-', 'accountnumber' => '1', 'created_at' => now(), 'updated_at' => now()]);

        $this->hook(['from' => '6281234567890@s.whatsapp.net', 'message' => 'Status rilis?', 'pushName' => 'Nadia P', 'id' => 'ABC1'])->assertOk();
        $this->hook(['from' => '6281234567890@s.whatsapp.net', 'message' => 'Status rilis?', 'id' => 'ABC1'])->assertJson(['stored' => false]); // MPWA retry
        $this->hook(['from' => '+62 812-3456-7890', 'message' => 'Halo lagi'])->assertOk();

        $c = Conversation::sole();
        $this->assertSame('6281234567890', $c->phone);
        $this->assertSame($artist->id, $c->user_id);
        $this->assertSame(2, $c->unread_count);
        $this->assertTrue($c->awaiting_reply);
        $this->assertSame('Halo lagi', $c->last_preview);
        $this->assertSame(2, $c->messages()->count());
    }

    public function test_webhook_ignores_groups_own_messages_and_empty(): void
    {
        $this->hook(['from' => '120363@g.us', 'message' => 'grup']);
        $this->hook(['from' => '6281234567890', 'participant' => '628111', 'message' => 'grup']);
        $this->hook(['from' => '6281234567890', 'fromMe' => true, 'message' => 'echo']);
        $this->hook(['from' => '6280000000001', 'message' => 'own number']);
        $this->hook(['from' => '6281234567890', 'message' => '']);
        $this->assertSame(0, Conversation::count());
    }

    public function test_webhook_saves_real_images_only(): void
    {
        Storage::fake('local');
        $png = base64_encode(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
        $this->hook(['from' => '6281234567890', 'message' => '', 'bufferImage' => $png]);
        $this->hook(['from' => '6281234567890', 'message' => '', 'bufferImage' => base64_encode('<?php echo 1;')]);

        $this->assertSame(1, Message::count());
        $m = Message::sole();
        Storage::disk('local')->assertExists($m->media_path);
        $this->assertStringEndsWith('.png', $m->media_path);

        $this->actingAs($this->admin())->get(route('admin.cs.media', $m))->assertOk();
    }

    public function test_every_staff_member_can_open_artists_cannot_and_opening_marks_read(): void
    {
        $this->hook(['from' => '6281234567890', 'message' => 'Halo']);
        $c = Conversation::sole();

        $artist = User::create(['name' => 'Artist', 'email' => 'artist@example.test', 'password' => 'x']);
        $artist->forceFill(['email_verified_at' => now()])->save();
        $this->actingAs($artist)->get('/crm/inbox')->assertForbidden();
        $this->actingAs($artist)->get('/crm')->assertForbidden();
        $this->actingAs($artist)->postJson("/crm/inbox/{$c->id}/send", ['body' => 'x'])->assertForbidden();

        $staff = $this->admin('view-reporting');
        $this->actingAs($staff)->get('/admin/cs-online?c='.$c->id)->assertRedirect(route('admin.cs.index', ['c' => $c->id]));
        $this->actingAs($staff)->get('/crm/inbox?c='.$c->id)->assertOk()->assertSee('Halo');
        $this->assertSame(0, $c->fresh()->unread_count);
    }

    public function test_status_follows_the_conversation_and_resolved_chats_leave_the_queue(): void
    {
        $this->hook(['from' => '6281234567890', 'message' => 'Halo']);
        $c = Conversation::sole();
        $staff = $this->admin();
        $this->assertSame('new', $c->status);

        $this->actingAs($staff)->post("/crm/inbox/{$c->id}", ['status' => 'done', 'category' => 'royalty'])->assertRedirect();
        $c->refresh();
        $this->assertSame(['done', 'royalty', false], [$c->status, $c->category, $c->awaiting_reply]);
        $this->assertNotNull($c->resolved_at);
        $this->actingAs($staff)->get('/crm/inbox')->assertDontSee('cs-item', false);
        $this->actingAs($staff)->get('/crm/inbox?tab=done')->assertSee('cs-item', false);

        $this->hook(['from' => '6281234567890', 'message' => 'Masih ada lagi']);
        $c->refresh();
        $this->assertSame('new', $c->status);
        $this->assertNull($c->resolved_at);
        $this->assertNotNull($c->waiting_since);

        app(CsInbox::class)->deliver($c->messages()->create(['direction' => 'out', 'body' => 'x', 'status' => 'sending']));
        $this->assertNull($c->fresh()->first_response_at); // a failed send is not a reply

        $this->actingAs($staff)->post("/crm/inbox/{$c->id}", ['status' => 'bogus'])->assertSessionHasErrors('status');
    }

    public function test_internal_note_is_never_sent_and_does_not_count_as_a_reply(): void
    {
        $this->hook(['from' => '6281234567890', 'message' => 'Halo']);
        $c = Conversation::sole();

        $this->actingAs($this->admin())->postJson("/crm/inbox/{$c->id}/note", ['body' => 'Cek settlement dulu'])->assertOk()->assertJson(['status' => 'note']);
        $note = Message::where('direction', 'int')->sole();
        $this->assertTrue($c->fresh()->awaiting_reply);
        $this->assertSame('Halo', $c->fresh()->last_preview);
        $this->actingAs($this->admin())->postJson("/crm/inbox/{$c->id}/retry/{$note->id}")->assertNotFound();
    }

    public function test_crm_pages_show_contact_details_and_royalty_but_no_bank_account(): void
    {
        $artist = User::create(['name' => 'Nadia', 'email' => 'nadia@example.test', 'password' => 'x']);
        DB::table('user_profiles')->insert(['userid' => $artist->id, 'firstname' => 'Nadia', 'lastname' => 'Putri', 'phone' => '081234567890', 'address1' => '-', 'zip' => '1', 'country' => 'ID', 'bankname' => '-', 'bankbranch' => '-', 'accountname' => '-', 'accountnumber' => '998877665544', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('settlements')->insert(['profileid' => $artist->profile->id, 'type' => 'aggregator', 'recipient_type' => 'App\\Models\\User\\Profile', 'recipient_id' => $artist->profile->id, 'quarter' => 3, 'year' => 2026, 'gross' => 1400000, 'aggregator' => 0, 'subtotal' => 1400000, 'tax' => 0, 'tax2' => 0, 'taxrate' => 0, 'taxrate2' => 0, 'total' => 1250000, 'skip_carryover_check' => 0, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        $this->hook(['from' => '6281234567890', 'message' => 'Royalti saya?']);
        $c = Conversation::sole();
        $staff = $this->admin('view-reporting');

        foreach (['/crm', '/crm/contacts', '/crm/contacts?q=nadia', '/crm/settings'] as $url) {
            $this->actingAs($staff)->get($url)->assertOk();
        }
        foreach (['/crm/contacts/'.$artist->id, '/crm/inbox?c='.$c->id] as $url) {
            $this->actingAs($staff)->get($url)->assertOk()->assertSee('Rp1.250.000')->assertDontSee('998877665544');
        }
        $this->actingAs($staff)->get('/crm/contacts/'.$staff->id)->assertNotFound(); // no artist profile
    }

    public function test_quick_replies_are_editable_and_offered_in_the_chat(): void
    {
        $staff = $this->admin();
        $this->assertGreaterThan(0, Template::count()); // seeded from config by the migration

        $this->actingAs($staff)->post('/crm/settings', ['label' => 'Jadwal', 'body' => 'Teks jadwal'])->assertRedirect();
        $t = Template::where('label', 'Jadwal')->sole();
        $this->actingAs($staff)->put("/crm/settings/{$t->id}", ['label' => 'Jadwal', 'body' => 'Teks baru'])->assertRedirect();
        $this->hook(['from' => '6281234567890', 'message' => 'Halo']);
        $this->actingAs($staff)->get('/crm/inbox?c='.Conversation::sole()->id)->assertSee('Teks baru');
        $this->actingAs($staff)->delete("/crm/settings/{$t->id}")->assertRedirect();
        $this->assertNull(Template::find($t->id));
    }

    public function test_message_text_is_escaped(): void
    {
        $this->hook(['from' => '6281234567890', 'pushName' => '<b>x</b>', 'message' => '<script>alert(1)</script>']);
        $c = Conversation::sole();
        $this->actingAs($this->admin())->get('/crm/inbox?c='.$c->id)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
    }

    public function test_send_without_gateway_fails_cleanly_and_can_be_retried(): void
    {
        $this->hook(['from' => '6281234567890', 'message' => 'Halo']);
        $c = Conversation::sole();
        $admin = $this->admin();

        $res = $this->actingAs($admin)->postJson("/crm/inbox/{$c->id}/send", ['body' => 'Balasan rahasia'])->assertOk()->assertJson(['status' => 'failed']);
        $m = Message::find($res->json('id'));
        $this->assertSame('out', $m->direction);
        $this->assertSame($admin->id, $m->sent_by);
        $this->assertFalse($c->fresh()->awaiting_reply);
        $this->assertSame(0, DB::table('logs')->where('context', 'like', '%Balasan rahasia%')->orWhere('message', 'like', '%Balasan rahasia%')->count());

        // Retry against an unreachable gateway: still a clean failure with the reason kept.
        config(['services.whatsapp.url' => 'http://127.0.0.1:1']);
        $this->actingAs($admin)->postJson("/crm/inbox/{$c->id}/retry/{$m->id}")->assertOk()->assertJson(['status' => 'failed']);
        $this->assertStringContainsString('WhatsApp Gateway', $m->fresh()->error);

        $other = Conversation::create(['phone' => '628999']);
        $this->actingAs($admin)->postJson("/crm/inbox/{$other->id}/retry/{$m->id}")->assertNotFound();
        $this->actingAs($admin)->postJson("/crm/inbox/{$c->id}/send", ['body' => ''])->assertUnprocessable();
    }

    public function test_assign_and_priority_are_logged_and_poll_returns_new_messages(): void
    {
        $this->hook(['from' => '6281234567890', 'message' => 'Halo']);
        $c = Conversation::sole();
        $admin = $this->admin();

        $this->actingAs($admin)->post("/crm/inbox/{$c->id}", ['assigned_to' => $admin->id, 'priority' => 'high'])->assertRedirect();
        $c->refresh();
        $this->assertSame($admin->id, $c->assigned_to);
        $this->assertSame('high', $c->priority);
        $this->assertEqualsCanonicalizing(['created', 'assigned', 'priority'], $c->activities()->pluck('action')->all());

        $first = Message::sole()->id;
        $this->hook(['from' => '6281234567890', 'message' => 'Pesan kedua']);
        $poll = $this->actingAs($admin)->getJson("/crm/inbox/poll?c={$c->id}&after={$first}&tab=assigned")->assertOk();
        $this->assertStringContainsString('Pesan kedua', $poll->json('messages'));
        $this->assertSame(1, $poll->json('stats.high'));
        $this->assertSame(1, $poll->json('stats.mine'));
        $this->assertStringContainsString('Pesan kedua', $poll->json('list'));
    }

    public function test_webhook_url_is_created_with_password_and_shown_in_settings(): void
    {
        $admin = $this->admin('manage-settings');
        $old = $this->secret;
        $this->actingAs($admin)->post('/admin/settings/wa/webhook', ['webhook_password' => 'wrong'])->assertSessionHasErrors('webhook_password');
        $this->assertSame($old, CsInbox::webhookSecret());

        $this->actingAs($admin)->post('/admin/settings/wa/webhook', ['webhook_password' => 'secret-pass'])->assertSessionHasNoErrors();
        $new = CsInbox::webhookSecret();
        $this->assertNotSame($old, $new);
        $this->assertNotSame($new, DB::table('app_settings')->where('key', 'wa.webhook_secret')->value('value')); // stored encrypted
        $this->actingAs($admin)->get('/admin/settings')->assertSee(route('webhooks.mpwa', $new));
        $this->hook(['from' => '6281234567890', 'message' => 'x'], $old)->assertNotFound();
    }

    public function test_phone_normalisation(): void
    {
        foreach (['081234567890', '+62 812-3456-7890', '6281234567890@s.whatsapp.net', '62-812-3456-7890'] as $raw) {
            $this->assertSame('6281234567890', CsInbox::normalizePhone($raw), $raw);
        }
    }
}
