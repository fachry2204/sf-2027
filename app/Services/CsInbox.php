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

/** CS Online: stores WhatsApp messages from the MPWA webhook and sends replies through WhatsAppService. */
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

        return DB::transaction(function () use ($phone, $name, $body, $image, $waId) {
            $conversation = Conversation::lockForUpdate()->firstOrNew(['phone' => $phone]);
            if ($waId && $conversation->exists && $conversation->messages()->where('wa_id', $waId)->exists()) {
                return null; // MPWA retried the same message
            }

            $isNew = ! $conversation->exists;
            $wasWaiting = $conversation->awaiting_reply;
            $conversation->name = $name ?: $conversation->name;
            $conversation->user_id ??= $this->matchArtist($phone);
            $conversation->unread_count = ($conversation->unread_count ?? 0) + 1;
            $conversation->awaiting_reply = true;
            $conversation->waiting_since = $wasWaiting ? ($conversation->waiting_since ?? now()) : now();
            // A new message reopens a resolved chat; one we were waiting on is back with us.
            $conversation->status = match ($conversation->status) {
                'open', 'waiting' => 'open',
                default => 'new',
            };
            $conversation->resolved_at = null;
            $conversation->last_preview = Str::limit($body !== '' ? $body : '['.__('Image').']', 180);
            $conversation->last_message_at = now();
            $conversation->save();

            $message = $conversation->messages()->create([
                'direction' => 'in',
                'body' => $body !== '' ? $body : null,
                'media_path' => $image ? $this->storeImage($image) : null,
                'wa_id' => $waId,
                'status' => 'received',
            ]);

            if ($isNew || ! $wasWaiting) {
                $this->log($conversation, null, $isNew ? 'created' : 'received');
            }

            return $message;
        });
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
            if (! config('services.whatsapp.url')) {
                throw new \RuntimeException(__('WhatsApp gateway is not set up.'));
            }
            WhatsAppService::singleSend($message->conversation->phone, $message->body);
            $message->forceFill(['status' => 'sent', 'error' => null])->save();
            $conversation = $message->conversation;
            $conversation->update(['status' => 'waiting', 'resolved_at' => null, 'first_response_at' => $conversation->first_response_at ?? now()]);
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
