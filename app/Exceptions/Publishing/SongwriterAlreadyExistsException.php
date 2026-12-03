<?php

namespace App\Exceptions\Publishing;

use Exception;

class SongwriterAlreadyExistsException extends Exception
{
    public function __construct($email)
    {
        parent::__construct(__('Songwriter with email :email already exists under your profile.', ['email' => $email]));
    }
}
