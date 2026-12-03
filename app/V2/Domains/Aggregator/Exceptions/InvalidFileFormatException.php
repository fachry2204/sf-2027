<?php

namespace App\V2\Domains\Aggregator\Exceptions;

use Exception;

class InvalidFileFormatException extends Exception
{
    protected $currentFileFormat;
    protected $allowedFileFormats;

    public function __construct($currentFileFormat, array $allowedFileFormats)
    {
        $this->currentFileFormat = $currentFileFormat;
        $this->allowedFileFormats = $allowedFileFormats;

        parent::__construct(__('Invalid file format: :current. Allowed formats: :allowed', [
            'current' => $currentFileFormat,
            'allowed' => implode(', ', $allowedFileFormats),
        ]));
    }
}
