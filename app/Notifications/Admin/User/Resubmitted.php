<?php

namespace App\Notifications\Admin\User;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Traits\Localizable;

use App\Notifications\Channels\DatabaseChannel;
use App\Services\WhatsAppService;

class Resubmitted extends Notification implements ShouldQueue
{
    use Queueable, Localizable;

    protected $user;
    protected $subject;
    protected $content;
    protected $link;

    public function __construct(\App\Models\User\User $user)
    {
        // Built in the default language (fallback_locale; app.locale is overwritten by
        // SetLocale): the UI language belongs to whoever acted, not the recipient (DI-6).
        $this->withLocale(config('app.fallback_locale'), function () use ($user) {
            $this->user = $user;
            $this->subject = __('Registration Resubmitted for Re-review');
            $this->content = [
                'A user has resubmitted their profile for re-review: ' . $user->email . '.',
                'Please re-verify their updated data.',
                'Thank you',
            ];
            $this->link = route('admin.users.show', $user->id);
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
            'route'   => [
                'name' => 'admin.users.show',
                'id'   => $this->user->id,
            ],
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->subject)
            ->line($this->content[0])
            ->line($this->content[1])
            ->action(__('Open registration'), $this->link)
            ->line($this->content[2]);
    }

    public function toWhatsAppService(object $notifiable)
    {
        return '*'. $this->subject ."*\n\n"
            . $this->content[0] . "\n\n"
            . $this->content[1] . "\n\n"
            . $this->link . "\n\n"
            . $this->content[2] . "\n\n";
    }
}