<?php

namespace App\V2\Domains\Aggregator\Exceptions;

use Exception;

class InvalidPreReleaseDate extends Exception
{
    public function __construct($message)
    {
        parent::__construct($message);
    }
}