<?php

namespace App\Http\Controllers;

use App\Models\File;
use App\Services\FileStreamer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class FileController extends Controller
{
    public function __construct(private readonly FileStreamer $streamer)
    {
    }

    public function access(File $file, Request $request)
    {
        $this->ensureAuthorized($file, $request);

        return $this->serve($file, $request);
    }

    public function signee($token, File $file, Request $request)
    {
        $this->verifyHash($file, $request);

        $signee = $request->signee;

        if (! $signee || ! optional($signee->publishing)->profileid
            || $signee->publishing->profileid !== $file->profileid) {
            abort(403, 'Unauthorized');
        }

        return $this->serve($file, $request);
    }

    protected function ensureAuthorized(File $file, Request $request): void
    {
        $this->verifyHash($file, $request);

        $user = current_user();
        $isOwner = $user && $user->profile && (int) $user->profile->id === (int) $file->profileid;

        if (! (Gate::allows('admin') || $isOwner)) {
            abort(403, 'Unauthorized');
        }

        // Release audio masters are download-gated for admin viewers who lack the
        // download permission (e.g. Partner). Owners keep access to their own files.
        if (! $isOwner
            && in_array($file->type, ['full', 'trimmed'], true)
            && ! ($user && $user->can('download-release-files'))) {
            abort(403, 'Unauthorized');
        }

        // Identity and money documents are not for every staff role.
        $needs = match (true) {
            in_array($file->type, ['signature', 'ktp', 'npwppersonal', 'nibcompany', 'npwpcompany', 'deed', 'establishment'], true) => 'view-users',
            in_array($file->type, ['slip', 'tax', 'tax_invoice'], true) => 'view-transactions',
            default => null,
        };
        if (! $isOwner && $needs && ! ($user && $user->can($needs))) {
            abort(403, 'Unauthorized');
        }
    }

    protected function verifyHash(File $file, Request $request): void
    {
        if (! hash_equals(hash_hmac('sha256', $file->id.'|'.$file->updated_at, config('app.key')), (string) $request->hash)) {
            abort(403, 'Unauthorized');
        }
    }

    protected function serve(File $file, Request $request)
    {
        return $this->streamer->stream($file, $request->boolean('dl'));
    }
}
