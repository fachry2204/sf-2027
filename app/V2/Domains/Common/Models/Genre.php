<?php

namespace App\V2\Domains\Common\Models;

use Illuminate\Database\Eloquent\Model;

class Genre extends Model
{
    protected $table = '_genres';
    protected $primaryKey = 'id';

    public $timestamps = true;
    protected $fillable = [
        'name',
        'is_active',
    ];
}