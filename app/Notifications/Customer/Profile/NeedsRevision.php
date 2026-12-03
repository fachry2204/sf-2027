<?php

namespace App\Notifications\Customer\Profile;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Traits\Localizable;

use App\Notifications\Channels\DatabaseChannel;
use App\Services\WhatsAppService;

class NeedsRevision extends Notification implements ShouldQueue
{
    use Queueable, Localizable;

    protected $profile;
    protected $items;
    protected $reason;
    protected $subject;
    protected $content;
    protected $link;

    public function __construct(\App\Models\User\Profile $profile, array $items, ?string $reason)
    {
        // Account status messages are always Indonesian, including the mail template around them.
        $this->locale = 'id';
        $this->withLocale($this->locale, function () use ($profile, $items, $reason) {
            $this->profile = $profile;
            $this->items = $items;
            $this->reason = $reason;
            $this->subject = __('Registration Needs Revision');

            $catalog = config('profile-revision.items');
            $labels = collect($items)->map(fn ($k) => __($catalog[$k] ?? $k))->values();

            $this->content = [
                __('Your registration could not be verified. Please update the following and resubmit:'),
                $labels,
                $this->reason ? __('Note: ') . $this->reason : null,
                __('Thank you'),
            ];
            $this->link = route('profile');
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
            'message' => __('Your registration needs revision. Update your profile and resubmit.', [], 'id'),
            'route'   => ['name' => 'profile'],
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject($this->subject)
            ->line($this->content[0]);

        foreach ($this->content[1] as $label) {
            $mail->line('- ' . $label);
        }

        if ($this->content[2]) {
            $mail->line($this->content[2]);
        }

        return $mail
            ->action(__('Update Profile', [], 'id'), $this->link)
            ->line($this->content[3]);
    }

    public function toWhatsAppService(object $notifiable)
    {
        $lines = ['*' . $this->subject . '*', '', $this->content[0]];
        foreach ($this->content[1] as $label) {
            $lines[] = '- ' . $label;
        }
        if ($this->content[2]) {
            $lines[] = '';
            $lines[] = $this->content[2];
        }
        $lines[] = '';
        $lines[] = $this->link;
        $lines[] = '';
        $lines[] = $this->content[3];

        return implode("\n", $lines);
    }
}