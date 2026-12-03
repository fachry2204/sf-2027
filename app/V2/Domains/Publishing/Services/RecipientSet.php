<?php

namespace App\V2\Domains\Publishing\Services;

use Illuminate\Notifications\Notification;

/**
 * Who a roster change will be told about, resolved but not yet sent.
 *
 * Resolution runs INSIDE the writing transaction, because the history line has
 * to state how many people will hear. Sending runs AFTER it commits, because a
 * rolled back amendment must announce nothing. Holding the two apart is the
 * whole reason this is a value object and not a method that mails as it goes.
 */
final class RecipientSet
{
    /** @param  array<int, array{notifiable: object, notification: Notification}>  $envelopes */
    public function __construct(
        public readonly array $envelopes = [],
        public readonly int $songwriters = 0,
        public readonly int $owners = 0,
        public readonly int $skipped = 0,
        public readonly int $invited = 0,
    ) {
    }

    public function isEmpty(): bool
    {
        return $this->envelopes === [] && $this->invited === 0;
    }

    /** Signing invitations are counted inside the transaction and sent after it, like everything else here. */
    public function withInvited(int $count): self
    {
        return new self($this->envelopes, $this->songwriters, $this->owners, $this->skipped, $count);
    }

    /**
     * The sentence appended to the history message.
     *
     * Says "queued", not "sent". These go through the database queue, so at the
     * moment this line is written nothing has been delivered and delivery cannot
     * be known. If the worker never runs, the line still reads honestly.
     */
    public function summary(): string
    {
        if ($this->isEmpty() && $this->skipped === 0) {
            return 'Notifications: none.';
        }

        $parts = [sprintf(
            'queued for %d songwriter(s) and %d request owner(s)',
            $this->songwriters,
            $this->owners,
        )];

        if ($this->invited > 0) {
            $parts[] = sprintf('%d signing invitation(s) queued', $this->invited);
        }

        if ($this->skipped > 0) {
            $parts[] = sprintf('%d skipped, no email on file', $this->skipped);
        }

        return 'Notifications: ' . implode('; ', $parts) . '.';
    }
}
