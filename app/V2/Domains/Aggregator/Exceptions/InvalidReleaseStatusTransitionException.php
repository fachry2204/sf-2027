<?php

namespace App\V2\Domains\Aggregator\Exceptions;

use Exception;

class InvalidReleaseStatusTransitionException extends Exception
{
    public function __construct(string $statusBefore, string $statusAfter)
    {
        parent::__construct(__('Cannot transition release from :from to :to.', [
            'from' => $statusBefore,
            'to' => $statusAfter,
        ]));
    }
}
