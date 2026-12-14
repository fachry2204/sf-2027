<?php

namespace Tests\Feature;

use App\Models\Access\Permission;
use App\Models\Access\Role;
use App\Models\Cs\Article;
use App\Models\Cs\Conversation;
use App\Models\Cs\Message;
use App\Models\Cs\StaffMessage;
use App\Models\Cs\Ticket;
use App\Models\Setting;
use App\Models\User\User;
use App\Services\CsInbox;
use App\Services\CsMemory;
use App\Services\CsSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CrmStageTwoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.whatsapp.url' => null]);
    }

    private function user(string $name, bool $staff = false): User
    {
        $user = User::create(['name' => $name, 'email' => uniqid().'@example.test', 'password' => 'x']);
        $user->forceFill(['email_verified_at' => now()])->save();
        if ($staff) {
            $user->roles()->attach(Role::create(['name' => 'R'.uniqid(), 'description' => 'x']));
        } else {
            DB::table('user_profiles')->insert(['userid' => $user->id, 'firstname' => $name, 'lastname' => 'Uji', 'phone' => '0812'.$user->id, 'status' => 'pending', 'address1' => '-', 'zip' => '1', 'country' => 'ID', 'bankname' => '-', 'bankbranch' => '-', 'accountname' => '-', 'accountnumber' => '1', 'created_at' => now(), 'updated_at' => now()]);
        }

        return $user;
    }

    public function test_web_chat_shows_only_your_own_messages_and_never_internal_notes(): void
    {
        $artist = $this->user('Nadia');
        $other = $this->user('Orang');
        $staff = $this->user('Staf', true);

        $this->actingAs($artist)->post('/support', ['body' => 'Halo dari web'])->assertRedirect();
        $chat = Conversation::sole();
        $this->assertSame(['web', $artist->id, 'new'], [$chat->channel, $chat->user_id, $chat->status]);

        app(CsInbox::class)->note($chat, 'CATATAN-RAHASIA', $staff);
        $this->actingAs($staff)->postJson("/crm/inbox/{$chat->id}/send", ['body' => 'Balasan tim'])->assertJson(['status' => 'sent']); // no gateway needed
        $this->assertSame('waiting', $chat->fresh()->status);

        $this->actingAs($artist)->get('/support/'.$chat->id)->assertOk()->assertSee('Halo dari web')->assertSee('Balasan tim')->assertDontSee('CATATAN-RAHASIA');
        $this->assertStringNotContainsString('CATATAN-RAHASIA', $this->getJson("/support/{$chat->id}/poll")->json('html'));
        // Someone else's chat does not exist for them.
        $this->actingAs($other)->get('/support')->assertOk()->assertDontSee('Halo dari web');
        $this->actingAs($other)->get('/support/'.$chat->id)->assertNotFound();
        $this->actingAs($other)->getJson("/support/{$chat->id}/poll")->assertNotFound();
        $this->actingAs($other)->post('/support/'.$chat->id, ['body' => 'susup'])->assertNotFound();
        $this->actingAs($other)->post("/support/{$chat->id}/reopen")->assertNotFound();

        // Each channel has its own inbox; an old link lands on the right one.
        $this->actingAs($staff)->get('/crm/webchat?c='.$chat->id)->assertOk()->assertSee('Halo dari web')->assertDontSee('(WhatsApp)');
        $this->actingAs($staff)->get('/crm/inbox')->assertOk()->assertDontSee('Halo dari web');
        $this->actingAs($staff)->get('/crm/inbox?c='.$chat->id)->assertRedirect('/crm/webchat?c='.$chat->id);
    }

    public function test_web_chat_offers_only_your_own_releases_and_publishing(): void
    {
        $artist = $this->user('Nadia');
        $other = $this->user('Orang');
        foreach ([[$artist, 'LaguKu'], [$other, 'LaguOrang']] as [$user, $title]) {
            $user->profile->releases()->create(['type' => 'single', 'title' => $title, 'upc' => '123', 'status' => 'released', 'primaryartists' => json_encode([['name' => 'Band '.$title]]), 'releaseddate' => '2026-01-05']);
        }

        $this->actingAs($artist)->get('/support/new')->assertOk()->assertSee('LaguKu')->assertSee('Judul Rilisan : LaguKu')->assertSee('Nama Artis : Band LaguKu')->assertSee('UPC : 123')->assertSee('ISRC : -')->assertSee('Tanggal Release : 5 January 2026')->assertDontSee('LaguOrang');
    }

    public function test_ai_answers_from_its_knowledge_or_leaves_the_chat_to_staff(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-14 10:00', 'Asia/Jakarta')->utc()); // a Monday, office open
        Setting::write('gemini_key', Crypt::encryptString('test-key'));
        Setting::write('gemini_model', 'gemini-test-flash');
        Http::fakeSequence()
            ->push(['candidates' => [['content' => ['parts' => [['text' => 'Tiga hari kerja, kak.']]]]]])
            ->push(['candidates' => [['content' => ['parts' => [['text' => 'HANDOFF']]]]]])
            ->push(['candidates' => [['content' => ['parts' => [['text' => 'Draf jawaban']]]]]])
            // The test kernel replays earlier after-response jobs, so later calls must keep answering.
            ->whenEmpty(Http::response(['candidates' => [['content' => ['parts' => [['text' => 'Draf jawaban']]]]]]));
        $artist = $this->user('Nadia');
        $staff = $this->user('Staf', true);

        $this->actingAs($staff)->put('/crm/ai', ['ai_mode' => 'auto', 'ai_instructions' => 'Ramah', 'ai_knowledge' => 'Review tiga hari.'])->assertRedirect();
        $this->actingAs($staff)->put('/crm/hours', ['open' => '09:00', 'close' => '17:00', 'away' => 'a', 'rating' => 'b']);
        $this->assertSame('auto', CsSettings::all()['ai_mode']); // the other form keeps it
        $this->actingAs($staff)->get('/crm/settings')->assertOk()->assertSee('Review tiga hari.')->assertDontSee('name="gemini_key"', false); // staff without manage-settings

        $inbox = app(CsInbox::class);
        $chat = $inbox->receiveWeb($artist, 'Berapa lama review?')->conversation;
        app(CsInbox::class)->note($chat, 'CATATAN-RAHASIA', $staff);
        $inbox->answer($chat->fresh());
        $this->assertSame('Tiga hari kerja, Kak Nadia.', Message::where('direction', 'out')->sole()->body); // no note added
        $this->assertTrue($chat->fresh()->awaiting_reply); // staff still sees it
        Http::assertSent(fn ($request) => ! str_contains($request->body(), 'CATATAN-RAHASIA') && ! str_contains($request->body(), $artist->email));

        $inbox->answer($chat->fresh()); // HANDOFF: the artist is told a person will answer, once
        $this->assertSame(2, Message::where('direction', 'out')->count());
        $this->assertStringContainsString('tim kami yang akan membantu', Message::where('direction', 'out')->latest('id')->value('body'));
        $this->actingAs($artist)->get('/support/'.$chat->id)->assertSee('Robot-SoundFresh');

        // Assigned: answers the waiting question at once, even though staff replied recently.
        // (Reply first: the test kernel replays earlier after-response jobs on the next request.)
        $inbox = app(CsInbox::class);
        $inbox->send($chat, 'Dibalas orang', $staff);
        $chat->messages()->create(['direction' => 'in', 'body' => 'Pertanyaan lagi', 'status' => 'received']);
        $this->actingAs($artist)->post("/crm/inbox/{$chat->id}/ai")->assertForbidden();
        $this->actingAs($staff)->post("/crm/inbox/{$chat->id}/ai")->assertSessionHas('status');
        $this->assertTrue($chat->fresh()->ai_assigned);
        $this->assertStringContainsString('Draf jawaban', $chat->messages()->latest('id')->value('body'));
        // A staff reply takes the chat back.
        $inbox->send($chat->fresh(), 'Saya ambil alih', $staff);
        $this->assertFalse($chat->fresh()->ai_assigned);

        $inbox->send($chat->fresh(), 'Saya bantu ya', $staff);
        $sent = Message::count();
        $inbox->answer($chat->fresh()); // staff have it: the AI stays out
        $this->assertSame($sent, Message::count());
        $this->actingAs($staff)->get('/crm/webchat?c='.$chat->id)->assertSee('value="assign"', false);

        Carbon::setTestNow(Carbon::parse('2026-12-14 20:00', 'Asia/Jakarta')->utc()); // office closed
        $this->actingAs($staff)->get('/crm/webchat?c='.$chat->id)->assertSee('value="take"', false);
        $this->actingAs($staff)->post("/crm/inbox/{$chat->id}/ai", ['do' => 'take']);
        $sent = Message::count();
        $inbox->answer($chat->fresh()); // just taken over: not talked over, even after hours
        $this->assertSame($sent, Message::count());
        Carbon::setTestNow(now()->addMinutes(31));
        $inbox->answer($chat->fresh());
        $this->assertSame($sent + 1, Message::count());
    }

    public function test_outside_business_hours_one_automatic_reply_and_the_chat_stays_unanswered(): void
    {
        CsSettings::save(['hours_on' => true, 'days' => [1, 2, 3, 4, 5], 'open' => '09:00', 'close' => '18:00', 'away' => 'Kami sedang tutup', 'rating_on' => false, 'rating' => 'x']);
        Carbon::setTestNow(Carbon::parse('2026-12-14 20:00', 'Asia/Jakarta')->utc()); // a Monday evening
        $artist = $this->user('Nadia');

        // Called directly: the test kernel would replay earlier after-response jobs on every request.
        $first = app(CsInbox::class)->receiveWeb($artist, 'satu')->conversation;
        app(CsInbox::class)->receiveWeb($artist, 'dua', $first);
        $this->app->terminate();

        $this->assertSame(1, Message::where('body', 'like', '%Kami sedang tutup')->count());
        $chat = Conversation::sole();
        $this->assertTrue($chat->awaiting_reply);
        $this->assertNull($chat->first_response_at);
        $this->assertTrue(CsSettings::isOpen(Carbon::parse('2026-12-14 10:00', 'Asia/Jakarta')));
        $this->assertFalse(CsSettings::isOpen(Carbon::parse('2026-12-13 10:00', 'Asia/Jakarta'))); // Sunday
    }

    public function test_a_resolved_chat_asks_for_a_rating_and_a_digit_answers_it(): void
    {
        CsSettings::save(['hours_on' => false, 'days' => [], 'open' => '09:00', 'close' => '18:00', 'away' => 'x', 'rating_on' => true, 'rating' => 'Nilai 1-5?']);
        $artist = $this->user('Nadia');
        $staff = $this->user('Staf', true);
        $this->actingAs($artist)->post('/support', ['body' => 'Halo']);
        $chat = Conversation::sole();

        $this->actingAs($staff)->post("/crm/inbox/{$chat->id}", ['status' => 'done']);
        $this->assertSame(1, Message::where('body', 'like', '%Nilai 1-5?')->count());
        $this->assertSame('done', $chat->fresh()->status);

        $this->actingAs($artist)->post('/support/'.$chat->id, ['body' => '5']);
        $this->assertSame([5, 'done', false], [$chat->fresh()->rating, $chat->fresh()->status, $chat->fresh()->awaiting_reply]);

        // Closed: already rated, so nothing more is taken until the artist continues it.
        $this->actingAs($artist)->post('/support/'.$chat->id, ['body' => '3'])->assertSessionHasErrors();
        $this->assertSame('done', $chat->fresh()->status);
        $this->actingAs($artist)->get('/support/'.$chat->id)->assertSee('This chat is finished.')->assertDontSee('id="cs-body"', false);
        $this->actingAs($artist)->getJson("/support/{$chat->id}/poll")->assertJson(['closed' => true]);

        $this->actingAs($artist)->post("/support/{$chat->id}/reopen")->assertRedirect('/support/'.$chat->id);
        $this->actingAs($artist)->get('/support/'.$chat->id)->assertSee('Halo')->assertSee('id="cs-body"', false);

        // A new conversation is a separate thread; the history lists both.
        $this->actingAs($artist)->post('/support', ['body' => 'Topik baru']);
        $this->assertSame(2, Conversation::count());
        $this->actingAs($artist)->get('/support')->assertSee('Topik baru')->assertSee('New conversation')->assertSee('/support/'.$chat->id, false);
        $this->actingAs($staff)->get('/crm/webchat')->assertSee('Topik baru');
    }

    public function test_the_bell_rings_for_the_other_side_and_clears_when_the_chat_is_opened(): void
    {
        $artist = $this->user('Nadia');
        $staff = $this->user('Staf', true);

        $this->actingAs($artist)->post('/support', ['body' => 'Halo']);
        $this->actingAs($artist)->post('/support/'.Conversation::sole()->id, ['body' => 'Halo lagi']);
        $chat = Conversation::sole();
        $this->assertSame(1, $staff->unreadNotifications()->count()); // one entry per chat
        $this->assertSame(0, $artist->unreadNotifications()->count());
        $this->actingAs($staff)->getJson('/notification/_ajax/poll')->assertJson(['count' => 1])->assertSee('Halo lagi');

        $this->actingAs($staff)->get('/crm/webchat?c='.$chat->id)->assertOk();
        $this->assertSame(0, $staff->unreadNotifications()->count());

        $this->actingAs($staff)->postJson("/crm/inbox/{$chat->id}/send", ['body' => 'Balasan tim']);
        $this->assertSame(1, $artist->unreadNotifications()->count());
        $this->actingAs($artist)->getJson('/notification/_ajax/poll')->assertJson(['count' => 1])->assertSee('Balasan tim');
        $this->assertStringContainsString('/support/'.$chat->id, $this->getJson('/notification/_ajax/poll')->json('html'));
        $this->actingAs($artist)->get('/support/'.$chat->id)->assertOk();
        $this->assertSame(0, $artist->unreadNotifications()->count());
    }

    public function test_quoting_never_reaches_a_staff_note_and_team_chat_is_private(): void
    {
        $artist = $this->user('Nadia');
        $staff = $this->user('Staf', true);
        $other = $this->user('Rekan', true);
        $third = $this->user('Ketiga', true);
        $inbox = app(CsInbox::class);
        $first = $inbox->receiveWeb($artist, 'Pertanyaan awal');
        $chat = $first->conversation;
        $note = $inbox->note($chat, 'RAHASIA', $staff);

        $this->actingAs($staff)->postJson("/crm/inbox/{$chat->id}/send", ['body' => 'Jawaban', 'reply_to' => $first->id]);
        $this->assertSame($first->id, Message::where('body', 'Jawaban')->sole()->reply_to_id);
        $this->actingAs($artist)->post('/support/'.$chat->id, ['body' => 'Coba kutip', 'reply_to' => $note->id]);
        $this->assertNull(Message::where('body', 'Coba kutip')->sole()->reply_to_id);
        $this->actingAs($artist)->get('/support/'.$chat->id)->assertSee('cs-quote', false)->assertDontSee('RAHASIA');

        $this->actingAs($staff)->post('/crm/team/forward/'.$first->id, ['to' => $other->id, 'note' => 'Tolong cek'])->assertRedirect('/crm/team?u='.$other->id);
        $this->assertSame(1, $other->unreadNotifications()->where('data->thread', 'team:'.$staff->id)->count());
        $this->actingAs($other)->get('/crm/team?u='.$staff->id)->assertOk()->assertSee('Tolong cek')->assertSee('Pertanyaan awal');
        $this->assertSame(0, StaffMessage::whereNull('read_at')->count());
        $this->actingAs($third)->get('/crm/team?u='.$staff->id)->assertOk()->assertDontSee('Tolong cek');
        $this->actingAs($staff)->post('/crm/team/'.$artist->id, ['body' => 'x'])->assertNotFound(); // staff only
        $this->actingAs($artist)->get('/crm/team')->assertForbidden();

        $this->actingAs($staff)->post("/crm/inbox/{$chat->id}", ['assigned_to' => $third->id]);
        $this->assertSame(1, $third->unreadNotifications()->where('data->thread', $chat->id)->count());
    }

    // On its own: the test kernel replays earlier after-response jobs on every later request.
    public function test_generated_knowledge_can_be_switched_on_for_the_ai_at_once(): void
    {
        Setting::write('gemini_key', Crypt::encryptString('test-key'));
        Setting::write('gemini_model', 'gemini-test-flash');
        Http::fake(['*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => "## Cara rilis lagu\nDaftar lalu unggah lagu."]]]]]])]);

        $this->actingAs($this->user('Staf', true))->post('/crm/articles/generate', ['ai_allowed' => 1]);
        $this->assertTrue(Article::sole()->ai_allowed);
    }

    public function test_knowledge_from_ai_and_files_and_answers_learned_from_staff(): void
    {
        Setting::write('gemini_key', Crypt::encryptString('test-key'));
        Setting::write('gemini_model', 'gemini-test-flash');
        Http::fake(['*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => "## Cara rilis lagu\nDaftar lalu unggah lagu."]]]]]])]);
        $artist = $this->user('Nadia');
        $staff = $this->user('Staf', true);

        $this->actingAs($staff)->post('/crm/articles/generate')->assertSessionHas('status');
        $this->assertFalse(Article::sole()->ai_allowed); // staff switch it on after reading
        $this->actingAs($staff)->patchJson('/crm/articles/'.Article::sole()->id.'/ai', ['ai_allowed' => true])->assertNoContent();
        $this->assertTrue(Article::sole()->ai_allowed);
        $this->actingAs($artist)->patchJson('/crm/articles/'.Article::sole()->id.'/ai', ['ai_allowed' => false])->assertForbidden();

        $path = tempnam(sys_get_temp_dir(), 'docx');
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::OVERWRITE);
        $zip->addFromString('word/document.xml', '<w:document><w:p><w:t>Review tiga hari kerja &amp; gratis.</w:t></w:p></w:document>');
        $zip->close();
        $this->actingAs($staff)->post('/crm/articles/upload', ['file' => new \Illuminate\Http\UploadedFile($path, 'Aturan.docx', null, null, true)])->assertSessionHas('status');
        $this->assertSame('Review tiga hari kerja & gratis.', Article::where('title', 'Aturan')->sole()->body);

        $inbox = app(CsInbox::class);
        $chat = $inbox->receiveWeb($artist, 'Berapa lama proses review rilisan?')->conversation;
        $inbox->send($chat, 'Review rilisan biasanya tiga hari kerja ya kak.', $staff);
        $inbox->send($chat->fresh(), 'Nomor rekening Anda 1234567890 sudah benar.', $staff);
        $past = CsMemory::similar('lama review rilisan berapa')->pluck('a')->all();
        $this->assertSame(['Review rilisan biasanya tiga hari kerja ya kak.'], $past); // personal details are never reused
        $this->actingAs($staff)->get('/crm/webchat?c='.$chat->id)->assertOk()->assertSee('tiga hari kerja ya kak', false);
    }

    public function test_the_star_poll_stays_until_answered_even_after_staff_reopen(): void
    {
        CsSettings::save(['rating_on' => true]);
        $artist = $this->user('Nadia');
        $staff = $this->user('Staf', true);
        $chat = app(CsInbox::class)->receiveWeb($artist, 'Halo')->conversation;

        $this->actingAs($staff)->post("/crm/inbox/{$chat->id}", ['status' => 'done']);
        $this->actingAs($staff)->post("/crm/inbox/{$chat->id}", ['status' => 'open']);
        $this->actingAs($artist)->get('/support/'.$chat->id)->assertSee('cs-stars', false)->assertSee('1 bintang');
        $this->actingAs($artist)->post("/support/{$chat->id}/rate", ['rating' => 9])->assertSessionHasErrors();
        $this->actingAs($artist)->post("/support/{$chat->id}/rate", ['rating' => 4, 'note' => 'Cepat dan ramah'])->assertRedirect('/support/'.$chat->id);
        $this->assertSame([4, 'Cepat dan ramah'], [$chat->fresh()->rating, $chat->fresh()->rating_note]);
        $this->actingAs($staff)->get('/crm/webchat?c='.$chat->id)->assertSee('Cepat dan ramah');
        $this->actingAs($artist)->get('/support/'.$chat->id)->assertDontSee('class="cs-stars"', false);
    }

    public function test_only_an_admin_with_the_permission_can_delete_a_chat(): void
    {
        $artist = $this->user('Nadia');
        $staff = $this->user('Staf', true);
        $admin = $this->user('Bos', true);
        $role = Role::create(['name' => 'Super Admin Uji', 'description' => 'x']);
        $role->permissions()->syncWithoutDetaching([Permission::where('slug', 'delete-cs-chats')->firstOrFail()->id]);
        $admin->roles()->attach($role);
        $chat = app(CsInbox::class)->receiveWeb($artist, 'Halo')->conversation;

        $this->actingAs($staff)->get('/crm/webchat?c='.$chat->id)->assertOk()->assertDontSee('cs-del', false);
        $this->actingAs($staff)->delete('/crm/inbox/'.$chat->id)->assertForbidden();
        $this->actingAs($admin)->get('/crm/webchat?c='.$chat->id)->assertSee('cs-del', false);
        $this->actingAs($admin)->delete('/crm/inbox/'.$chat->id)->assertRedirect('/crm/webchat');
        $this->assertNull($chat->fresh());
        $this->assertDatabaseMissing('cs_messages', ['conversation_id' => $chat->id]);
        $this->actingAs($artist)->get('/support/'.$chat->id)->assertNotFound();
    }

    public function test_category_and_transfer_from_the_reply_bar_and_the_robot_uses_the_name(): void
    {
        CsSettings::save(['rating_on' => true]);
        $artist = $this->user('Nadia');
        $staff = $this->user('Staf', true);
        $other = $this->user('Rudi', true);
        $chat = app(CsInbox::class)->receiveWeb($artist, 'Halo')->conversation;

        $this->actingAs($staff)->get('/crm/webchat?c='.$chat->id)->assertSee('cs-cat-form', false)->assertSee('cs-move-form', false);
        $this->actingAs($staff)->post('/crm/inbox/'.$chat->id, ['assigned_to' => $other->id])->assertRedirect('/crm/webchat?c='.$chat->id)->assertSessionHas('status');
        $this->assertSame($other->id, $chat->fresh()->assigned_to);
        $this->assertFalse($chat->fresh()->ai_assigned);
        $this->assertNotNull($chat->fresh()->staff_held_at);

        $this->actingAs($staff)->post('/crm/inbox/'.$chat->id, ['status' => 'done']);
        $this->assertStringContainsString('Kak '.$chat->fresh()->greetingName(), $chat->messages()->latest('id')->value('body'));
    }

    public function test_the_dashboard_counts_chats_tickets_and_team_work(): void
    {
        $artist = $this->user('Nadia');
        $staff = $this->user('Staf', true);
        $inbox = app(CsInbox::class);
        $chat = $inbox->receiveWeb($artist, 'Halo')->conversation;
        $inbox->send($chat, 'Siap kak', $staff);
        $this->actingAs($staff)->post('/crm/inbox/'.$chat->id, ['assigned_to' => $staff->id, 'category' => 'royalty']);
        \App\Models\Cs\Ticket::create(['conversation_id' => $chat->id, 'subject' => 'Cek royalti', 'status' => 'open', 'priority' => 'normal', 'due_on' => now()->subDays(2)]);

        $data = app(\App\Services\CrmDashboard::class)->data(7);
        $this->assertSame(['done' => 0, 'open' => 0, 'waiting' => 0, 'late' => 1], $data['tickets']);
        $this->assertSame(1, (int) $data['sources']['web']);
        $this->assertSame(100, $data['team']->first()['sla']);
        $this->assertSame(1, $data['replies']['staff']);
        $this->assertSame(1, array_sum($data['trend']['series']['in']));

        foreach (['', '?days=90', '?days=5'] as $query) {
            $this->actingAs($staff)->get('/crm'.$query)->assertOk()->assertSee('Cek royalti')->assertSee('SF-');
        }
        $this->actingAs($artist)->get('/crm')->assertForbidden();
    }

    public function test_polling_does_not_use_up_the_send_limit(): void
    {
        $artist = $this->user('Nadia');
        $chat = app(CsInbox::class)->receiveWeb($artist, 'Halo')->conversation;
        for ($i = 0; $i < 12; $i++) {
            $this->actingAs($artist)->getJson("/support/{$chat->id}/poll")->assertOk();
        }
        $this->actingAs($artist)->post('/support/'.$chat->id, ['body' => 'Halo lagi'])->assertRedirect('/support/'.$chat->id);
    }

    public function test_tickets_articles_tags_and_settings(): void
    {
        $artist = $this->user('Nadia');
        $staff = $this->user('Staf', true);

        foreach (['/crm', '/crm/tickets', '/crm/tickets/create?u='.$artist->id, '/crm/articles', '/crm/settings', '/crm/webchat'] as $url) {
            $this->actingAs($staff)->get($url)->assertOk();
            $this->actingAs($artist)->get($url)->assertForbidden();
        }

        $form = ['subject' => 'Takedown', 'priority' => 'high', 'status' => 'open', 'due_on' => '2020-01-01', 'user_id' => $artist->id];
        $this->actingAs($staff)->post('/crm/tickets', $form)->assertRedirect();
        $ticket = Ticket::sole();
        $this->assertSame(1, Ticket::overdue()->count());
        $this->actingAs($staff)->get('/crm/tickets?f=overdue')->assertSee('Takedown');
        $this->actingAs($staff)->put('/crm/tickets/'.$ticket->id, ['status' => 'done', 'user_id' => $staff->id] + $form)->assertRedirect();
        $this->assertSame([$artist->id, 'done'], [$ticket->fresh()->user_id, $ticket->fresh()->status]);
        $this->assertNotNull($ticket->fresh()->resolved_at);

        $this->actingAs($staff)->post('/crm/articles', ['title' => 'Lama review', 'body' => 'Tiga hari kerja', 'ai_allowed' => '1'])->assertRedirect();
        $this->assertTrue(Article::sole()->ai_allowed);
        $this->actingAs($artist)->post('/support', ['body' => 'Halo']);
        $this->actingAs($staff)->get('/crm/webchat?c='.Conversation::sole()->id)->assertSee('Lama review');

        $this->actingAs($staff)->post("/crm/contacts/{$artist->id}/tags", ['name' => 'VIP'])->assertRedirect();
        $this->actingAs($staff)->get('/crm/contacts?tag=vip')->assertSee('Nadia Uji');
        $this->actingAs($staff)->get('/crm/contacts?segment=label')->assertDontSee('Nadia Uji');
        $this->actingAs($staff)->get('/crm/contacts?segment=inactive')->assertSee('Nadia Uji');
        $this->actingAs($staff)->get('/crm/contacts/'.$artist->id)->assertSee('#vip')->assertSee('Takedown');

        $this->actingAs($staff)->put('/crm/hours', ['hours_on' => '1', 'days' => [1], 'open' => '10:00', 'close' => '09:00', 'away' => 'a', 'rating' => 'b'])->assertSessionHasErrors('close');
        $this->actingAs($staff)->put('/crm/hours', ['hours_on' => '1', 'days' => ['1', '6'], 'open' => '09:00', 'close' => '17:00', 'away' => 'a', 'rating' => 'b'])->assertRedirect();
        $this->assertSame([1, 6], CsSettings::all()['days']);
    }
}
