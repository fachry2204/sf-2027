<?php

namespace App\V2\Domains\Aggregator\Exceptions;

use Exception;

class ErrorCheckingMediaDurationException extends Exception
{
    public function __construct()
    {
        parent::__construct(__('Error checking media duration'));
    }
}