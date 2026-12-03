<?php

namespace App\V2\Domains\Common\Models;

use Illuminate\Database\Eloquent\Model;

class ProductionRole extends Model
{
    protected $table = '_productions';
    protected $primaryKey = 'id';

    public $timestamps = true;
    protected $fillable = [
        'name',
        'is_active',
    ];
}