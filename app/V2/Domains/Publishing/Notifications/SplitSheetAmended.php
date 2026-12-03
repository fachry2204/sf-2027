<?php

namespace App\V2\Domains\Publishing\Notifications;

use App\Enums\SongwriterRole;
use App\Notifications\Channels\DatabaseChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Traits\Localizable;

/**
 * The split sheet this person is named on has been amended by staff.
 *
 * NAMED FOR THE EVENT, not the audience, unlike the Guest* / Customer* classes
 * beside it. That convention breaks here by construction: one message serves a
 * guest co-writer who has no account and the registered customer who owns the
 * request, and picking either prefix would misdescribe half the recipients.
 *
 * Takes plain data, not models: one amendment sends this to everybody on the
 * sheet, and holding a model would rehydrate it once per recipient on the queue.
 */
class SplitSheetAmended extends Notification implements ShouldQueue
{
    use Queueable, Localizable;

    protected string $subject;
    protected string $headline;
    protected string $rosterHeading;
    /** @var array<int, string> */
    protected array $roster;
    protected ?string $reasonLine;
    protected string $closing;
    protected ?string $link;
    /** Kept for failed(): a failed_jobs row alone cannot say which amendment this was. */
    protected array $songs;

    /**
     * @param  array<int, string>  $songs  Titles this sheet decides the split for.
     * @param  array<int, array<string, mixed>>  $members  The roster as it now stands.
     * @param  string|null  $reason  The admin's stated reason, forwarded verbatim. Null on the
     *                               request-form path, which collects none.
     * @param  array{name: string, id: string|int}|null  $route  Deep link, when the recipient has one.
     */
    public function __construct(
        array $songs,
        array $members,
        ?string $reason = null,
        protected ?array $route = null,
    ) {
        $this->songs = array_values(array_filter($songs));

        // Built in the default language (fallback_locale; app.locale is overwritten by
        // SetLocale): the UI language belongs to whoever acted, not the recipient (DI-6).
        $this->withLocale(config('app.fallback_locale'), function () use ($members, $reason) {
            $titles = implode(', ', array_map(fn ($s) => '"' . $s . '"', $this->songs));

            $this->subject = __('Split Sheet Amended');
            $this->headline = $titles === ''
                ? 'A split sheet you are named on has been amended by the administrator.'
                : (count($this->songs) > 1
                    ? 'The split sheet used by ' . $titles . ' has been amended by the administrator.'
                    : 'The split sheet for ' . $titles . ' has been amended by the administrator.');

            $this->rosterHeading = 'The split sheet now reads:';
            $this->roster = array_map(fn (array $m) => sprintf(
                '%s — %s — %s%%',
                ($m['name'] ?? '') !== '' ? $m['name'] : '(unnamed)',
                SongwriterRole::tryFrom((string) ($m['role'] ?? ''))?->label() ?? ($m['role'] ?? ''),
                rtrim(rtrim(number_format((float) ($m['share'] ?? 0), 2), '0'), '.'),
            ), array_values($members));

            // Forwarded verbatim by decision. The amend form tells the admin this
            // text is sent, so it is written for this audience.
            $this->reasonLine = ($reason !== null && trim($reason) !== '')
                ? 'Reason given: ' . trim($reason)
                : null;

            $this->closing = 'No new signature is required. If this is not what you agreed to, please contact us.';
            $this->link = $this->route ? route($this->route['name'], $this->route['id']) : null;
        });
    }

    public function via(object $notifiable): array
    {
        return $notifiable instanceof AnonymousNotifiable ? ['mail'] : ['mail', DatabaseChannel::class];
    }

    public function toDatabase(object $notifiable): array
    {
        // The topbar reads data['route'] with isset(), so a link-less notice must
        // OMIT the key rather than carry a null.
        return array_filter([
            'subject' => $this->subject,
            'message' => $this->headline,
            'route' => $this->route,
        ], fn ($value) => $value !== null);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject($this->subject)
            ->line($this->headline)
            ->line($this->rosterHeading);

        foreach ($this->roster as $line) {
            $mail->line('• ' . $line);
        }

        if ($this->reasonLine) {
            $mail->line($this->reasonLine);
        }

        if ($this->link) {
            $mail->action(__('View'), $this->link);
        }

        return $mail->line($this->closing);
    }

    /**
     * Called by SendQueuedNotifications when the job gives up (it calls failed()
     * on the notification when the method exists).
     *
     * Without it the only trace is a failed_jobs row holding a serialised
     * payload — enough to retry, not enough to answer "which amendment never
     * reached anyone?". The history line claims these were QUEUED; this is how a
     * claim that turned out false becomes findable.
     */
    public function failed(\Throwable $e): void
    {
        Log::error('Split sheet amendment notice failed to send.', [
            'songs' => $this->songs,
            'message' => $e->getMessage(),
        ]);
    }
}
