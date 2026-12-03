<?php

namespace App\V2\Domains\Publishing\Notifications;

use App\Notifications\Channels\DatabaseChannel;
use App\V2\Domains\Publishing\Models\Signee;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Traits\Localizable;

/** Co-writer: the admin rejected the request. The split sheet is released unchanged. */
class GuestAdminRejected extends Notification implements ShouldQueue
{
    use Queueable, Localizable;

    protected string $subject;
    protected array $content;
    protected string $link;

    public function __construct(protected Signee $signee)
    {
        // Built in the default language (fallback_locale; app.locale is overwritten by
        // SetLocale): the UI language belongs to whoever acted, not the recipient (DI-6).
        $this->withLocale(config('app.fallback_locale'), function () use ($signee) {
            $publishing = $signee->publishing;
            $requestor = $publishing->requestor?->full_name ?? 'Customer';

            $this->subject = __('Publishing Request Rejected');
            $this->content = [
                'The publishing request with title "' . $publishing->title . '" requested by ' . $requestor . ' has been rejected by the administrator.',
                'Reason: ' . $publishing->reason,
                'Thank you',
            ];
            $this->link = route('v2.sign.publishing.show', $signee->token);
        });
    }

    public function via(object $notifiable): array
    {
        return $notifiable instanceof AnonymousNotifiable ? ['mail'] : ['mail', DatabaseChannel::class];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'subject' => $this->subject,
            'message' => $this->content[0],
            'route' => ['name' => 'v2.sign.publishing.show', 'id' => $this->signee->token],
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
}
