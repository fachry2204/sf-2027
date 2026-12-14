<?php

namespace App\Models\Cs;

use Illuminate\Database\Eloquent\Model;

/** A quick reply staff can drop into a chat. */
class Template extends Model
{
    protected $table = 'cs_templates';

    protected $fillable = ['label', 'body'];
}
