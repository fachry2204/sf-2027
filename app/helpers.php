<?php

use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver;

if(!function_exists('current_user')) {
    function current_user() {
        return session()->has('impersonate')
            ? \App\Models\User\User::find(session('impersonate'))
            : auth()->user();
    }
}

if(!function_exists('validateSignature')) {
    function validateSignature($signature)
    {
        // Create ImageManager instance
        $manager = new ImageManager(Driver::class);

        // Build signature image
        $signatureImage = $manager->read($signature);
        if($signatureImage) {

            // Create reference image
            $reference = $manager->create($signatureImage->width(), $signatureImage->height())->fill('ffffff');

            // Check signature image against reference
            $hash1 = $signatureImage->toJpeg()->toDataUri();
            $hash2 = $reference->toJpeg()->toDataUri();

            if($hash1 != $hash2) {
                return true;
            }
        }
        return false;
    }    
}

// if(!function_exists('getMonth')) {
//     function getMonth($month) {
//         return ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'][$month];
//     }
// }

if(!function_exists('error_message')) {
    /**
     * The text a person may see for a failure. Messages this application wrote are kept;
     * database, PHP and library errors are logged and replaced with a general sentence.
     */
    function error_message(\Throwable $e): string
    {
        $ours = in_array(get_class($e), [\Exception::class, \RuntimeException::class, \InvalidArgumentException::class], true)
            || str_starts_with(get_class($e), 'App\\')
            || $e instanceof \Illuminate\Validation\ValidationException
            || $e instanceof \Illuminate\Auth\Access\AuthorizationException
            || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

        if ($ours && ! preg_match('~SQLSTATE|cURL error|\.php\b|/var/|[A-Z]:\\\\~', $e->getMessage())) {
            return $e->getMessage();
        }

        report($e);

        return __('Something went wrong. Please try again.');
    }
}
