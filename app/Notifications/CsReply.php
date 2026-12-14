<?php

namespace App\Notifications;

use App\Models\User\User;
use App\Notifications\Channels\DatabaseChannel;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/** The bell entry for a chat message. Not queued: it has to show up at once. */
class CsReply extends Notification
{
    public function __construct(private int|string $thread, private string $subject, private string $text, private array $route) {}

    /** One unread entry per chat and person: a new message replaces the old one. */
    public static function ring(User $user, int|string $thread, string $subject, string $text, array $route): void
    {
        self::seen($user, $thread);
        $user->notify(new self($thread, $subject, $text, $route));
    }

    public static function seen(User $user, int|string $thread): void
    {
        $user->unreadNotifications()->where('type', self::class)->where('data->thread', $thread)->update(['read_at' => now()]);
    }

    public function via(object $notifiable): array
    {
        return [DatabaseChannel::class];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'subject' => $this->subject,
            'message' => Str::limit($this->text, 120),
            'route' => $this->route,
            'thread' => $this->thread,
        ];
    }
}
