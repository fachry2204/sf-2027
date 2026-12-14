<?php

namespace Tests\Feature;

use App\Models\Access\Role;
use App\Models\Cs\Article;
use App\Models\Cs\Conversation;
use App\Models\Cs\Message;
use App\Models\Cs\Ticket;
use App\Models\Setting;
use App\Models\User\User;
use App\Services\CsInbox;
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

        $this->actingAs($artist)->post('/support', ['body' => 'Halo dari web'])->assertRedirect('/support');
        $chat = Conversation::sole();
        $this->assertSame(['web', $artist->id, 'new'], [$chat->channel, $chat->user_id, $chat->status]);

        app(CsInbox::class)->note($chat, 'CATATAN-RAHASIA', $staff);
        $this->actingAs($staff)->postJson("/crm/inbox/{$chat->id}/send", ['body' => 'Balasan tim'])->assertJson(['status' => 'sent']); // no gateway needed
        $this->assertSame('waiting', $chat->fresh()->status);

        $this->actingAs($artist)->get('/support')->assertOk()->assertSee('Halo dari web')->assertSee('Balasan tim')->assertDontSee('CATATAN-RAHASIA');
        $this->assertStringNotContainsString('CATATAN-RAHASIA', $this->getJson('/support/poll')->json('html'));
        $this->actingAs($other)->get('/support')->assertOk()->assertDontSee('Halo dari web');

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
            $user->profile->releases()->create(['type' => 'single', 'title' => $title, 'upc' => '123', 'status' => 'released']);
        }

        $this->actingAs($artist)->get('/support')->assertOk()->assertSee('LaguKu')->assertSee('UPC: 123')->assertSee('Status: Published')->assertDontSee('LaguOrang');
    }

    public function test_ai_answers_from_its_knowledge_or_leaves_the_chat_to_staff(): void
    {
        Setting::write('gemini_key', Crypt::encryptString('test-key'));
        Setting::write('gemini_model', 'gemini-test-flash');
        Http::fakeSequence()
            ->push(['candidates' => [['content' => ['parts' => [['text' => 'Tiga hari kerja, kak.']]]]]])
            ->push(['candidates' => [['content' => ['parts' => [['text' => 'HANDOFF']]]]]])
            ->push(['candidates' => [['content' => ['parts' => [['text' => 'Draf jawaban']]]]]]);
        $artist = $this->user('Nadia');
        $staff = $this->user('Staf', true);

        $this->actingAs($staff)->put('/crm/ai', ['ai_mode' => 'auto', 'ai_instructions' => 'Ramah', 'ai_knowledge' => 'Review tiga hari.'])->assertRedirect();
        $this->actingAs($staff)->put('/crm/hours', ['open' => '09:00', 'close' => '17:00', 'away' => 'a', 'rating' => 'b']);
        $this->assertSame('auto', CsSettings::all()['ai_mode']); // the other form keeps it
        $this->actingAs($staff)->get('/crm/settings')->assertOk()->assertSee('Review tiga hari.');

        $inbox = app(CsInbox::class);
        $chat = $inbox->receiveWeb($artist, 'Berapa lama review?')->conversation;
        app(CsInbox::class)->note($chat, 'CATATAN-RAHASIA', $staff);
        $inbox->answer($chat->fresh());
        $this->assertStringStartsWith('Tiga hari kerja, kak.', Message::where('direction', 'out')->sole()->body);
        $this->assertTrue($chat->fresh()->awaiting_reply); // staff still sees it
        Http::assertSent(fn ($request) => ! str_contains($request->body(), 'CATATAN-RAHASIA') && ! str_contains($request->body(), $artist->email));

        $inbox->answer($chat->fresh()); // HANDOFF: nothing is sent
        $this->assertSame(1, Message::where('direction', 'out')->count());

        $this->actingAs($staff)->postJson("/crm/inbox/{$chat->id}/draft")->assertOk()->assertJson(['text' => 'Draf jawaban']);
        $this->actingAs($artist)->postJson("/crm/inbox/{$chat->id}/draft")->assertForbidden();

        $inbox->send($chat->fresh(), 'Saya bantu ya', $staff);
        $inbox->answer($chat->fresh()); // a person is on it
        Http::assertSentCount(3);
    }

    public function test_outside_business_hours_one_automatic_reply_and_the_chat_stays_unanswered(): void
    {
        CsSettings::save(['hours_on' => true, 'days' => [1, 2, 3, 4, 5], 'open' => '09:00', 'close' => '18:00', 'away' => 'Kami sedang tutup', 'rating_on' => false, 'rating' => 'x']);
        Carbon::setTestNow(Carbon::parse('2026-12-14 20:00', 'Asia/Jakarta')->utc()); // a Monday evening
        $artist = $this->user('Nadia');

        // Called directly: the test kernel would replay earlier after-response jobs on every request.
        app(CsInbox::class)->receiveWeb($artist, 'satu');
        app(CsInbox::class)->receiveWeb($artist, 'dua');
        $this->app->terminate();

        $this->assertSame(1, Message::where('body', 'Kami sedang tutup')->count());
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
        $this->assertSame(1, Message::where('body', 'Nilai 1-5?')->count());
        $this->assertSame('done', $chat->fresh()->status);

        $this->actingAs($artist)->post('/support', ['body' => '5']);
        $this->assertSame([5, 'done', false], [$chat->fresh()->rating, $chat->fresh()->status, $chat->fresh()->awaiting_reply]);

        $this->actingAs($artist)->post('/support', ['body' => '3']); // already answered: a normal message
        $this->assertSame('new', $chat->fresh()->status);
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
