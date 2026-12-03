<?php

namespace App\V2\Domains\Publishing\Notifications;

use App\Models\Publishing\Signee;
use App\Notifications\Guest\Publishing\Signing;

/** v1 mail, but the link opens the v2 signing page (which completes the split sheet). */
class GuestSigning extends Signing
{
    public function __construct(Signee $signee)
    {
        parent::__construct($signee);
        $this->link = route('v2.sign.publishing.show', $signee->token);
    }
}
