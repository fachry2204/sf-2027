<?php

namespace App\Notifications\Customer\Profile;

use App\Models\User\User;
use App\Notifications\Channels\DatabaseChannel;
use App\Services\WhatsAppService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Traits\Localizable;

/**
 * Tells a user their account status changed. "Needs revision" has its own notification.
 */
class StatusChanged extends Notification implements ShouldQueue
{
    use Queueable, Localizable;

    public const VERIFIED = 'verified';
    public const BLOCKED = 'blocked';
    public const UNBLOCKED = 'unblocked';
    public const RESUBMITTED = 'resubmitted';

    protected string $subject;
    protected string $message;
    protected ?string $note;
    protected string $route;

    public function __construct(public string $event, ?string $reason = null)
    {
        // Account status messages are always Indonesian, including the mail template around them.
        $this->locale = 'id';
        $this->withLocale($this->locale, function () use ($event, $reason) {
            [$this->subject, $this->message] = match ($event) {
                self::VERIFIED => [__('Your Account Is Active'), __('Your account has been verified and is now active.')],
                self::BLOCKED => [__('Your Account Is Blocked'), __('Your account has been blocked.')],
                self::UNBLOCKED => [__('Your Account Is Unblocked'), __('Your account has been unblocked and is back in review.')],
                self::RESUBMITTED => [__('Your Data Is Back In Review'), __('We received your changes. Our team will verify your data again.')],
            };
            $this->note = $reason ? __('Note: ') . $reason : null;
        });
        $this->route = $event === self::VERIFIED ? 'home' : 'pending';
    }

    /**
     * The status is already saved when this runs, so a delivery failure is reported, not thrown.
     */
    public static function tell(User $user, string $event, ?string $reason = null): void
    {
        rescue(fn () => $user->notify(new self($event, $reason)));
    }

    public function via(object $notifiable): array
    {
        // In-app first: it still lands when the mail server is down.
        return [DatabaseChannel::class, 'mail', WhatsAppService::class];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'subject' => $this->subject,
            'message' => $this->message,
            'route'   => ['name' => $this->route],
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->subject)->line($this->message);

        if ($this->note) {
            $mail->line($this->note);
        }

        return $mail->action('Soundfresh', route($this->route))->line(__('Thank you'));
    }

    public function toWhatsAppService(object $notifiable): string
    {
        return implode("\n\n", array_filter(['*' . $this->subject . '*', $this->message, $this->note, route($this->route), 'Terima kasih']));
    }
}
