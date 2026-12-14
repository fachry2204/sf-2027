<?php

namespace App\Services;

use App\Models\Cs\Activity;
use App\Models\Cs\Conversation;
use App\Models\Cs\Message;
use App\Models\Setting;
use App\Models\User\Profile;
use App\Models\User\User;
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
            $this->autoReply($message->conversation);
        }

        return $message;
    }

    /** A message an artist typed on the web chat page. */
    public function receiveWeb(User $user, string $body): Message
    {
        $message = DB::transaction(function () use ($user, $body) {
            $conversation = Conversation::lockForUpdate()->firstOrNew(['phone' => 'web:'.$user->id]);
            $conversation->channel = 'web';
            $conversation->user_id = $user->id;
            $conversation->name = $user->name;
            if ($this->takeRating($conversation, $body)) {
                return $conversation->messages()->create(['direction' => 'in', 'body' => $body, 'status' => 'received']);
            }

            return $this->incoming($conversation, $body);
        });
        $this->autoReply($message->conversation);

        return $message;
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
        if ($conversation->status === 'done' || ($settings['ai_mode'] !== 'auto' && ! $settings['hours_on'])) {
            return;
        }
        dispatch(fn () => app(self::class)->answer($conversation))->afterResponse();
    }

    /** The AI answers when it can; otherwise the once-per-half-day message outside business hours. */
    public function answer(Conversation $conversation): void
    {
        $settings = CsSettings::all();
        // Never talk over a person who is handling the chat, or one marked urgent.
        if ($settings['ai_mode'] === 'auto' && $conversation->priority !== 'high'
            && ! $conversation->messages()->where('direction', 'out')->whereNotNull('sent_by')->where('created_at', '>', now()->subHours(12))->exists()) {
            try {
                $reply = app(CsAi::class)->reply($conversation);
            } catch (\RuntimeException $e) {
                report($e);
                $reply = null;
            }
            if ($reply !== null) {
                $this->system($conversation, $reply."\n\n".__('(Automatic AI answer. Our team still reads this chat.)'));

                return;
            }
        }
        if ($settings['hours_on'] && ! CsSettings::isOpen() && ! $conversation->auto_replied_at?->gt(now()->subHours(12))) {
            $conversation->update(['auto_replied_at' => now()]);
            $this->system($conversation, $settings['away']);
        }
    }

    /** An automatic message: sent like a reply, but the chat still counts as unanswered. */
    public function system(Conversation $conversation, string $body): Message
    {
        return $this->deliver($conversation->messages()->create(['direction' => 'out', 'body' => $body, 'status' => 'sending']));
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
    public function send(Conversation $conversation, string $body, User $by): Message
    {
        $message = $conversation->messages()->create(['direction' => 'out', 'body' => $body, 'status' => 'sending', 'sent_by' => $by->id]);
        $conversation->update(['awaiting_reply' => false, 'waiting_since' => null, 'unread_count' => 0, 'last_preview' => Str::limit($body, 180), 'last_message_at' => now()]);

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
                WhatsAppService::singleSend($conversation->phone, $message->body);
            }
            $message->forceFill(['status' => 'sent', 'error' => null])->save();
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
