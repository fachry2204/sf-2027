<?php

namespace App\V2\Domains\Publishing\Notifications;

use App\Notifications\Channels\DatabaseChannel;
use App\Services\WhatsAppService;
use App\V2\Domains\Publishing\Models\Publishing;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Traits\Localizable;

/** Requester: the admin approved the request and the split sheet is established. */
class CustomerApproved extends Notification implements ShouldQueue
{
    use Queueable, Localizable;

    protected string $subject;
    protected array $content;
    protected string $link;

    public function __construct(protected Publishing $publishing)
    {
        // Built in the default language (fallback_locale; app.locale is overwritten by
        // SetLocale): the UI language belongs to whoever acted, not the recipient (DI-6).
        $this->withLocale(config('app.fallback_locale'), function () use ($publishing) {
            $this->subject = __('Publishing Request Approved');
            $this->content = [
                'Your publishing request with title "' . $publishing->title . '" has been approved by the administrator.',
                'The split sheet for this song is now established.',
                'Thank you',
            ];
            $this->link = route('v2.publishing.show', $publishing->id);
        });
    }

    public function via(object $notifiable): array
    {
        return ['mail', DatabaseChannel::class, WhatsAppService::class];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'subject' => $this->subject,
            'message' => $this->content[0],
            'route' => ['name' => 'v2.publishing.show', 'id' => $this->publishing->id],
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->subject)
            ->line($this->content[0])
            ->line($this->content[1])
            ->action(__('View Request'), $this->link)
            ->line($this->content[2]);
    }

    public function toWhatsAppService(object $notifiable): string
    {
        return '*' . $this->subject . "*\n\n" . $this->content[0] . "\n\n" . $this->content[1] . "\n\n" . $this->link;
    }
}
