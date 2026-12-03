<?php

namespace App\V2\Domains\Aggregator\Exceptions;

use Exception;

class InvalidAudioBitDepthException extends Exception
{
    protected $currentBitDepth;
    protected $allowedBitDepths;

    public function __construct($currentBitDepth, array $allowedBitDepths)
    {
        $this->currentBitDepth = $currentBitDepth;
        $this->allowedBitDepths = $allowedBitDepths;

        // i18n: the list joiner is translated on its own; bit depths are numbers.
        $allowed = implode(' ' . __('or') . ' ', $allowedBitDepths);

        parent::__construct($currentBitDepth === null
            ? __('Invalid audio bit depth: unknown bits. Supported bit depth is :allowed bit.', ['allowed' => $allowed])
            : __('Invalid audio bit depth: :current bits. Supported bit depth is :allowed bit.', [
                'current' => $currentBitDepth,
                'allowed' => $allowed,
            ]));
    }
}
