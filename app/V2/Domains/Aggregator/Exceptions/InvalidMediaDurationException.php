<?php

namespace App\V2\Domains\Aggregator\Exceptions;

use Exception;

class InvalidMediaDurationException extends Exception
{
    protected $currentDuration;
    protected $allowedDuration;

    public function __construct($currentDuration, int $allowedDuration)
    {
        $this->currentDuration = $currentDuration;
        $this->allowedDuration = $allowedDuration;

        parent::__construct(__('Invalid media duration: :current seconds. Allowed duration less than :allowed seconds.', [
            'current' => $currentDuration,
            'allowed' => $allowedDuration,
        ]));
    }
}
