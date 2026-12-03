<?php

namespace App\V2\Domains\Publishing\Notifications;

use App\Models\Publishing\Signee;
use App\Notifications\Guest\Publishing\Completed;

/** v1 mail, but the link opens the v2 signing page. */
class GuestCompleted extends Completed
{
    public function __construct(Signee $signee)
    {
        parent::__construct($signee);
        $this->link = route('v2.sign.publishing.show', $signee->token);
    }
}
