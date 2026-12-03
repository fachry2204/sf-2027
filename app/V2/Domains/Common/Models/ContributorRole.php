<?php

namespace App\V2\Domains\Common\Models;

use Illuminate\Database\Eloquent\Model;

class ContributorRole extends Model
{
    protected $table = '_contributors';
    protected $primaryKey = 'id';

    public $timestamps = true;
    protected $fillable = [
        'name',
        'is_active',
    ];
}