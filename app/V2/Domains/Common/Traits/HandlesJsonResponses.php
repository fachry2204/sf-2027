<?php

namespace App\V2\Domains\Common\Traits;

use App\V2\Domains\Common\Helpers\ResponseBuilder;
use Illuminate\Validation\ValidationException;

/**
 * Shared response helpers for /v2/session controllers.
 *
 * Use this trait in any v2 controller that talks to the React SPA so every
 * controller emits the same envelope: { success, message, part, position, errors }.
 */
trait HandlesJsonResponses
{
    /** 200 envelope with optional extra data. */
    protected function jsonSuccess(array $data = [])
    {
        return ResponseBuilder::success($data);
    }

    /** 422 envelope for a validation failure. */
    protected function jsonValidationError(ValidationException $e, string $part = 'release')
    {
        return ResponseBuilder::validationError($e, $part);
    }

    /**
     * 422 envelope for a domain failure thrown as a plain exception rather than
     * a ValidationException (an invalid status transition, a media-format check).
     * The exception's message is what the user needs to see, so it is surfaced
     * under a single key instead of collapsing into a 500 "Something went wrong."
     */
    protected function jsonDomainError(\Throwable $th, string $key = 'status', string $part = 'release')
    {
        return $this->jsonValidationError(
            ValidationException::withMessages([$key => [error_message($th)]]),
            $part
        );
    }

    /** 500 envelope — logs the real message, returns a safe generic body. */
    protected function jsonError(\Throwable $th, string $logMessage)
    {
        return ResponseBuilder::error($th, $logMessage);
    }
}
