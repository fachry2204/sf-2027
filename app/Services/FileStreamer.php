<?php

namespace App\Services;

use App\Models\File;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

/** Streams a stored File to the browser. Callers authorise access first. */
class FileStreamer
{
    public function stream(File $file, bool $download = false)
    {
        // Only previewable types render inline; anything else (e.g. HTML/SVG) is forced to download.
        $inlineTypes = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'image/gif', 'audio/wav', 'audio/x-wav', 'audio/flac', 'audio/x-flac', 'audio/mpeg'];
        $disposition = ($download || ! in_array($file->mime_type, $inlineTypes, true))
            ? ResponseHeaderBag::DISPOSITION_ATTACHMENT
            : ResponseHeaderBag::DISPOSITION_INLINE;

        $headers = [
            'Content-Type' => $file->mime_type ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ];

        $identifier = (string) $file->identifier;

        if ($identifier === '') {
            return $this->streamBackup($file, $headers);
        }

        // Storage::disk('local')->path() does not strip '..' — guard before any FS call.
        if (str_contains($identifier, '..')
            || str_starts_with($identifier, '/')
            || str_starts_with($identifier, '\\')) {
            abort(404, 'File not found');
        }

        $disk = Storage::disk($file->disk);

        if (! $disk->exists($identifier)) {
            abort(404, 'File not found');
        }

        if ($file->disk === 'local') {
            return response()
                ->file($disk->path($identifier), $headers)
                ->setContentDisposition($disposition, $file->original_name);
        }

        return $disk->response($identifier, $file->original_name, $headers, $disposition);
    }

    protected function streamBackup(File $file, array $headers)
    {
        $identifier = (string) $file->backup_identifier;

        if ($identifier === ''
            || str_contains($identifier, '..')
            || str_starts_with($identifier, '/')
            || str_starts_with($identifier, '\\')) {
            abort(404, 'File not found');
        }

        $disk = Storage::disk('ftp');

        if (! $disk->exists($identifier)) {
            abort(404, 'File not found');
        }

        $stream = $disk->readStream($identifier);

        if (! is_resource($stream)) {
            abort(404, 'File not found');
        }

        if ($file->size) {
            $headers['Content-Length'] = (string) $file->size;
        }

        $filename = $file->original_name ?: 'download';
        $headers['Content-Disposition'] = HeaderUtils::makeDisposition(
            ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            $filename,
            $filename
        );

        return response()->stream(function () use ($stream) {
            fpassthru($stream);
            fclose($stream);
        }, 200, $headers);
    }
}
