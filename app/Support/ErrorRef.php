<?php

namespace App\Support;

/** One short reference code per request, shown on the error page and written to the log. */
class ErrorRef
{
    public static function get(): string
    {
        $attributes = request()->attributes;
        if (! $attributes->has('error_ref')) {
            $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789'; // no 0/O/1/I: easy to read out loud
            $pick = function () use ($alphabet) {
                $out = '';
                for ($i = 0; $i < 4; $i++) $out .= $alphabet[random_int(0, 30)];
                return $out;
            };
            $attributes->set('error_ref', 'DS-'.$pick().'-'.$pick());
        }

        return $attributes->get('error_ref');
    }
}
