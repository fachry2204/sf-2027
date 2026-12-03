<?php

namespace App\V2\Domains\Publishing\Notifications;

use App\Notifications\Channels\DatabaseChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Traits\Localizable;

/**
 * This person is no longer on the split sheet.
 *
 * Deliberately carries NO roster. They have been taken off the agreement, so
 * the new split is not theirs to see — the amendment notice shows it to the
 * people it now binds.
 *
 * Also reaches someone whose EMAIL was corrected, because a correction is
 * indistinguishable from a removal plus an addition (see RosterDiff). Telling
 * the old address is the right outcome either way.
 */
class SplitSheetRemoved extends Notification implements ShouldQueue
{
    use Queueable, Localizable;

    protected string $subject;
    protected string $headline;
    protected ?string $reasonLine;
    protected string $closing;
    protected array $songs;

    /** @param  array<int, string>  $songs */
    public function __construct(array $songs, ?string $reason = null)
    {
        $this->songs = array_values(array_filter($songs));

        $this->withLocale(config('app.fallback_locale'), function () use ($reason) {
            $titles = implode(', ', array_map(fn ($s) => '"' . $s . '"', $this->songs));

            $this->subject = __('Removed From a Split Sheet');
            $this->headline = $titles === ''
                ? 'You have been removed from a split sheet by the administrator.'
                : 'You have been removed from the split sheet for ' . $titles . ' by the administrator.';

            $this->reasonLine = ($reason !== null && trim($reason) !== '')
                ? 'Reason given: ' . trim($reason)
                : null;

            $this->closing = 'If you believe this is a mistake, please contact us.';
        });
    }

    public function via(object $notifiable): array
    {
        return $notifiable instanceof AnonymousNotifiable ? ['mail'] : ['mail', DatabaseChannel::class];
    }

    public function toDatabase(object $notifiable): array
    {
        // No route: the thing they would click is the thing they have lost access to.
        return ['subject' => $this->subject, 'message' => $this->headline];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->subject)->line($this->headline);

        if ($this->reasonLine) {
            $mail->line($this->reasonLine);
        }

        return $mail->line($this->closing);
    }

    /** See SplitSheetAmended::failed() — same reason, same shape. */
    public function failed(\Throwable $e): void
    {
        Log::error('Split sheet removal notice failed to send.', [
            'songs' => $this->songs,
            'message' => $e->getMessage(),
        ]);
    }
}
