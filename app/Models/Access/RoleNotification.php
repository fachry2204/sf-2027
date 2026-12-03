<?php

namespace App\Models\Access;

use Illuminate\Database\Eloquent\Model;

class RoleNotification extends Model
{
    protected $table = 'access_role_notifications';

    protected $fillable = [
        'role_id',
        'category',
    ];
}
