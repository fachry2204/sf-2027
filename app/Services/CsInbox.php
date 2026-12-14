<?php

namespace App\Services;

use App\Models\Cs\Activity;
use App\Models\Cs\Conversation;
use App\Models\Cs\Message;
use App\Models\Setting;
use App\Models\User\Profile;
use App\Models\User\User;
use App\Notifications\CsReply;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * CRM chats: WhatsApp (MPWA webhook in, WhatsAppService out) and web chat (stored only).
 * An outgoing message with no sender is automatic and never changes the conversation's state.
 */
class CsInbox
{
    public const SECRET_KEY = 'wa.webhook_secret';

    private const MAX_IMAGE_BYTES = 5 * 1024 * 1024;

    /** 08xx, +62 8xx, 62-8xx and 628xx@s.whatsapp.net all become 628xx. */
    public static function normalizePhone(?string $raw): string
    {
        $digits = preg_replace('/\D/', '', Str::before((string) $raw, '@'));

        return str_starts_with($digits, '0') ? '62'.substr($digits, 1) : $digits;
    }

    public static function webhookSecret(): ?string
    {
        $stored = Setting::read(self::SECRET_KEY);
        if (! $stored) {
            return null;
        }
        try {
            return Crypt::decryptString($stored);
        } catch (DecryptException $e) {
            return null;
        }
    }

    public static function regenerateSecret(): string
    {
        $secret = Str::random(40);
        Setting::write(self::SECRET_KEY, Crypt::encryptString($secret));

        return $secret;
    }

    /**
     * Stores one incoming MPWA webhook message. Returns null for anything that is not a
     * private incoming message (groups, our own echoes, status updates, duplicates, empty).
     * Field names differ between MPWA versions, so several are accepted.
     */
    public function receive(array $p): ?Message
    {
        $from = (string) ($p['from'] ?? $p['sender'] ?? $p['number'] ?? '');
        $isGroup = str_contains($from, '@g.us') || ! empty($p['participant']) || filter_var($p['isGroup'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if ($from === '' || $isGroup || filter_var($p['fromMe'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return null;
        }

        $phone = self::normalizePhone($from);
        if (strlen($phone) < 8 || strlen($phone) > 20 || $phone === self::normalizePhone(config('services.whatsapp.number'))) {
            return null;
        }

        $body = $p['message'] ?? $p['text'] ?? $p['body'] ?? '';
        if (is_array($body)) {
            $body = $body['text'] ?? $body['conversation'] ?? $body['caption'] ?? '';
        }
        $body = Str::limit(trim((string) $body), 4000, '');
        $image = $this->decodeImage($p['bufferImage'] ?? null);
        if ($body === '' && ! $image) {
            return null;
        }

        $waId = $p['id'] ?? ($p['key']['id'] ?? null);
        $waId = is_scalar($waId) ? Str::limit((string) $waId, 100, '') : null;
        $name = $p['pushName'] ?? $p['pushname'] ?? $p['name'] ?? null;
        $name = is_scalar($name) ? Str::limit(trim(strip_tags((string) $name)), 150, '') : null;

        $message = DB::transaction(function () use ($phone, $name, $body, $image, $waId) {
            $conversation = Conversation::lockForUpdate()->firstOrNew(['phone' => $phone]);
            if ($waId && $conversation->exists && $conversation->messages()->where('wa_id', $waId)->exists()) {
                return null; // MPWA retried the same message
            }

            $conversation->name = $name ?: $conversation->name;
            $conversation->user_id ??= $this->matchArtist($phone);
            if ($this->takeRating($conversation, $body)) {
                return $conversation->messages()->create(['direction' => 'in', 'body' => $body, 'wa_id' => $waId, 'status' => 'received']);
            }

            return $this->incoming($conversation, $body, $image ? $this->storeImage($image) : null, $waId);
        });
        if ($message) {
            $this->ringStaff($message);
            $this->autoReply($message->conversation);
        }

        return $message;
    }

    /** A message an artist typed on the web chat page; without a conversation it starts a new one. */
    public function receiveWeb(User $user, string $body, ?Conversation $chat = null, ?int $replyTo = null): Message
    {
        $message = DB::transaction(function () use ($user, $body, $chat, $replyTo) {
            // `phone` is unique, so each web chat gets its own key.
            $conversation = $chat ? Conversation::lockForUpdate()->findOrFail($chat->id) : new Conversation(['phone' => 'web:'.$user->id.':'.Str::random(8)]);
            $conversation->channel = 'web';
            $conversation->user_id = $user->id;
            $conversation->name = $user->name;
            if ($this->takeRating($conversation, $body)) {
                return $conversation->messages()->create(['direction' => 'in', 'body' => $body, 'status' => 'received']);
            }

            $message = $this->incoming($conversation, $body);
            if ($quoted = $this->quotable($conversation, $replyTo)) {
                $message->update(['reply_to_id' => $quoted]);
            }

            return $message;
        });
        $this->ringStaff($message);
        $this->autoReply($message->conversation);

        return $message;
    }

    /** The person handling the chat, or all staff while nobody is. */
    private function ringStaff(Message $message): void
    {
        $chat = $message->conversation;
        if ($chat->status === 'done') {
            return; // only a rating
        }
        $staff = User::whereHas('roles')->when($chat->assigned_to, fn ($q, $id) => $q->whereKey($id))->get();
        $route = ['name' => $chat->channel === 'web' ? 'admin.cs.web' : 'admin.cs.index', 'id' => ['c' => $chat->id]];
        foreach ($staff as $user) {
            CsReply::ring($user, $chat->id, 'Pesan baru: '.$chat->displayName(), $message->body ?? '[Gambar]', $route);
        }
    }

    /** Puts a new incoming message into the queue. */
    private function incoming(Conversation $conversation, string $body, ?string $media = null, ?string $waId = null): Message
    {
        $isNew = ! $conversation->exists;
        $wasWaiting = $conversation->awaiting_reply;
        $conversation->unread_count = ($conversation->unread_count ?? 0) + 1;
        $conversation->awaiting_reply = true;
        $conversation->waiting_since = $wasWaiting ? ($conversation->waiting_since ?? now()) : now();
        // A new message reopens a resolved chat; one we were waiting on is back with us.
        $conversation->status = in_array($conversation->status, ['open', 'waiting'], true) ? 'open' : 'new';
        $conversation->resolved_at = null;
        $conversation->rating_asked_at = null;
        $conversation->last_preview = Str::limit($body !== '' ? $body : '['.__('Image').']', 180);
        $conversation->last_message_at = now();
        $conversation->save();

        $message = $conversation->messages()->create([
            'direction' => 'in',
            'body' => $body !== '' ? $body : null,
            'media_path' => $media,
            'wa_id' => $waId,
            'status' => 'received',
        ]);

        if ($isNew || ! $wasWaiting) {
            $this->log($conversation, null, $isNew ? 'created' : 'received');
        }

        return $message;
    }

    /** A lone 1-5 within two days of our question is a rating, not a reason to reopen the chat. */
    private function takeRating(Conversation $conversation, string $body): bool
    {
        if ($conversation->status !== 'done' || ! $conversation->rating_asked_at?->gt(now()->subDays(2)) || ! preg_match('/^[1-5]$/', $body)) {
            return false;
        }
        $conversation->fill(['rating' => (int) $body, 'rating_asked_at' => null, 'last_message_at' => now()])->save();
        $this->log($conversation, null, 'rated', $body);

        return true;
    }

    /** Runs only after the response, so the webhook and the artist's page stay fast. */
    private function autoReply(Conversation $conversation): void
    {
        $settings = CsSettings::all();
        if ($conversation->status === 'done' || ($settings['ai_mode'] === 'off' && ! $settings['hours_on'])) {
            return;
        }
        // Closed office: give staff 2 minutes to answer first. Needs a queue worker: with the sync driver the AI answers at once.
        if ($settings['hours_on'] && ! CsSettings::isOpen() && ! $conversation->ai_assigned && config('queue.default') !== 'sync') {
            $id = $conversation->id;
            dispatch(function () use ($id) {
                $c = Conversation::find($id);
                if ($c && $c->messages()->whereIn('direction', ['in', 'out'])->latest('id')->value('direction') === 'in') {
                    app(self::class)->answer($c);
                }
            })->delay(now()->addMinutes(2));

            return;
        }
        dispatch(fn () => app(self::class)->answer($conversation))->afterResponse();
    }

    private const HANDOFF_NOTICE = 'Baik kak, untuk pertanyaan ini tim kami yang akan membantu langsung ya. Mohon ditunggu.';

    /** The AI answers when it can; otherwise a once-per-half-day note says who will. */
    public function answer(Conversation $conversation): void
    {
        $settings = CsSettings::all();
        $unanswered = false;
        if ($conversation->aiActive($settings)) {
            try {
                $reply = app(CsAi::class)->reply($conversation);
            } catch (\RuntimeException $e) {
                report($e);
                $reply = null;
            }
            if ($reply !== null) {
                // Gemini takes a while: staff may have taken the chat in the meantime.
                if (! $conversation->refresh()->aiActive($settings)) {
                    return;
                }
                $this->system($conversation, $reply);

                return;
            }
            $unanswered = true;
            if ($conversation->ai_assigned) {
                $conversation->update(['ai_assigned' => false]);
                $this->log($conversation, null, 'ai_handoff');
            }
        }
        $away = $settings['hours_on'] && ! CsSettings::isOpen();
        if (($away || $unanswered) && ! $conversation->auto_replied_at?->gt(now()->subHours(12))) {
            $conversation->update(['auto_replied_at' => now()]);
            $this->system($conversation, $away ? $settings['away'] : self::HANDOFF_NOTICE);
        }
    }

    /**
     * "Assign to AI": it answers the waiting question and the next ones too. Gemini can take longer
     * than the web server waits, so the answer is written after the page has loaded.
     * Returns why it could not, and then nothing changes.
     */
    public function assignAi(Conversation $conversation, User $by): ?string
    {
        if ($conversation->status === 'done') {
            return __('Reopen the chat first.');
        }
        $conversation->update(['ai_assigned' => true, 'staff_held_at' => null]);
        $this->log($conversation, $by, 'ai_assigned');
        if ($conversation->messages()->whereIn('direction', ['in', 'out'])->latest('id')->value('direction') === 'in') {
            dispatch(fn () => app(self::class)->answer($conversation->fresh()))->afterResponse();
        }

        return null;
    }

    /** "Take over": the AI stops and the chat is the staff's again. */
    public function takeOver(Conversation $conversation, User $by): void
    {
        $conversation->update(['ai_assigned' => false, 'staff_held_at' => now()]);
        $this->log($conversation, $by, 'ai_stopped');
    }

    /** An automatic message: sent like a reply, but the chat still counts as unanswered. */
    public function system(Conversation $conversation, string $body): Message
    {
        return $this->deliver($conversation->messages()->create(['direction' => 'out', 'body' => $this->greet($conversation, $body), 'status' => 'sending']));
    }

    /** Every automatic message calls the person "Kak <name>". Done here, so the name never goes to Gemini. */
    private function greet(Conversation $conversation, string $body): string
    {
        $name = $conversation->greetingName();
        if (! $name || mb_stripos($body, 'kak '.$name) !== false) {
            return $body;
        }
        $body = preg_replace_callback('/\bkak\b/iu', fn () => 'Kak '.$name, $body, 1, $found);

        return $found ? $body : 'Kak '.$name.', '.$body;
    }

    public function askRating(Conversation $conversation): void
    {
        $settings = CsSettings::all();
        if ($settings['rating_on']) {
            $conversation->forceFill(['rating_asked_at' => now()])->save();
            $this->system($conversation, $settings['rating']);
        }
    }

    /** Saves the reply first, then sends it; a gateway failure leaves a failed message that can be retried. */
    /** A reply may only quote what both sides can see, in the same chat: never a staff note. */
    private function quotable(Conversation $conversation, ?int $id): ?int
    {
        return $id ? $conversation->messages()->whereIn('direction', ['in', 'out'])->whereKey($id)->value('id') : null;
    }

    public function send(Conversation $conversation, string $body, User $by, ?int $replyTo = null): Message
    {
        $message = $conversation->messages()->create(['direction' => 'out', 'body' => $body, 'status' => 'sending', 'sent_by' => $by->id, 'reply_to_id' => $this->quotable($conversation, $replyTo)]);
        $conversation->update(['awaiting_reply' => false, 'waiting_since' => null, 'unread_count' => 0, 'ai_assigned' => false, 'staff_held_at' => now(), 'last_preview' => Str::limit($body, 180), 'last_message_at' => now()]);

        return $this->deliver($message);
    }

    /** Internal note: visible to staff only and never handed to the gateway. */
    public function note(Conversation $conversation, string $body, User $by): Message
    {
        return $conversation->messages()->create(['direction' => 'int', 'body' => $body, 'status' => 'note', 'sent_by' => $by->id]);
    }

    public function deliver(Message $message): Message
    {
        try {
            $conversation = $message->conversation;
            // A web chat reply is read from the database by the artist's page.
            if ($conversation->channel !== 'web') {
                if (! config('services.whatsapp.url')) {
                    throw new \RuntimeException(__('WhatsApp gateway is not set up.'));
                }
                // WhatsApp shows a "> " line as a quote.
                $quote = $message->quoted?->body;
                WhatsAppService::singleSend($conversation->phone, ($quote ? '> '.Str::limit(Str::squish($quote), 80)."\n" : '').$message->body);
            }
            $message->forceFill(['status' => 'sent', 'error' => null])->save();
            if ($conversation->channel === 'web' && $conversation->user) {
                CsReply::ring($conversation->user, $conversation->id, 'Balasan dari SoundFresh', $message->body, ['name' => 'support.show', 'id' => $conversation->id]);
            }
            if ($message->sent_by) {
                $conversation->update(['status' => 'waiting', 'resolved_at' => null, 'first_response_at' => $conversation->first_response_at ?? now()]);
            }
        } catch (\Throwable $e) {
            // No message text in the log, only where it went and why it failed.
            Log::warning('CS Online reply failed', ['conversation' => $message->conversation_id, 'error' => $e->getMessage()]);
            $message->forceFill(['status' => 'failed', 'error' => Str::limit($e->getMessage(), 180)])->save();
        }

        return $message;
    }

    public function log(Conversation $conversation, ?User $by, string $action, ?string $detail = null): void
    {
        Activity::create(['conversation_id' => $conversation->id, 'user_id' => $by?->id, 'action' => $action, 'detail' => $detail ? Str::limit($detail, 180) : null, 'created_at' => now()]);
    }

    private function matchArtist(string $phone): ?int
    {
        $local = '0'.substr($phone, 2);
        $variants = [$phone, '+'.$phone, $local, substr($phone, 2)];

        return Profile::whereIn('phone', $variants)->whereNotNull('userid')->value('userid');
    }

    /** Base64 image from MPWA; anything that is not a real image under 5 MB is dropped. */
    private function decodeImage(mixed $buffer): ?string
    {
        if (! is_string($buffer) || $buffer === '' || strlen($buffer) > self::MAX_IMAGE_BYTES * 1.4) {
            return null;
        }
        $bytes = base64_decode(Str::after($buffer, 'base64,'), true);

        return $bytes !== false && @getimagesizefromstring($bytes) !== false ? $bytes : null;
    }

    private function storeImage(string $bytes): string
    {
        $type = getimagesizefromstring($bytes)[2] ?? IMAGETYPE_JPEG;
        $path = 'cs-media/'.Str::uuid().image_type_to_extension($type);
        Storage::disk('local')->put($path, $bytes);

        return $path;
    }
}
