<?php

namespace App\V2\Domains\Common\Helpers;

use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Shared response envelope for the /v2/session JSON API.
 *
 * Every v2 controller and the global exception handler emit the same shape:
 *
 *   { "success": bool, "message": string, "part": "release"|"track"|null,
 *     "position": int|null, "errors": { field: [messages] } }
 *
 * Keep envelope construction here so no controller re-implements it.
 */
class ResponseBuilder
{
    /**
     * Build a 422 validation-failure envelope. Track-level errors are keyed
     * tracks.N.* so the frontend can jump to the offending step/track.
     */
    public static function validationError(ValidationException $e, string $part = 'release'): \Illuminate\Http\JsonResponse
    {
        $errors = $e->errors();
        $isTrack = count(array_filter(
            array_keys($errors),
            fn ($k) => str_starts_with($k, 'tracks.')
        )) > 0;

        return response()->json([
            'success' => false,
            'message' => error_message($e) ?: __('Validation failed.'),
            'part' => $isTrack ? 'track' : $part,
            'position' => null,
            'errors' => $errors,
        ], 422);
    }

    /**
     * Build a 500 fallback envelope. Logs the real message, returns a safe
     * generic body (no internals leaked to the client).
     */
    public static function error(\Throwable $th, string $logMessage): \Illuminate\Http\JsonResponse
    {
        Log::error($logMessage, [
            'message' => $th->getMessage(),
            'user' => current_user()?->id,
        ]);

        return response()->json([
            'success' => false,
            'message' => __('Something went wrong.'),
            'part' => null,
            'position' => null,
            'errors' => [],
        ], 500);
    }

    /** Build a 200 success envelope. */
    public static function success(array $data = []): \Illuminate\Http\JsonResponse
    {
        return response()->json(array_merge(['success' => true], $data), 200);
    }
}
