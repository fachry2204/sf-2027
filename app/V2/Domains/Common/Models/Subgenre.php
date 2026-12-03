<?php

namespace App\V2\Domains\Common\Models;

use Illuminate\Database\Eloquent\Model;

class Subgenre extends Model
{
    protected $table = '_subgenres';
    protected $primaryKey = 'id';

    public $timestamps = true;
    protected $fillable = [
        'name',
        'is_active',
    ];
}