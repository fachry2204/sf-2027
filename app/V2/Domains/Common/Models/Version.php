<?php

namespace App\V2\Domains\Common\Models;

use Illuminate\Database\Eloquent\Model;

class Version extends Model
{
    protected $table = '_versions';
    protected $primaryKey = 'id';

    public $timestamps = true;
    protected $fillable = [
        'name',
        'is_active',
    ];
}