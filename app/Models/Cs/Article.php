<?php

namespace App\Models\Cs;

use Illuminate\Database\Eloquent\Model;

/** A knowledge base answer staff can drop into a chat. */
class Article extends Model
{
    protected $table = 'cs_articles';

    protected $fillable = ['title', 'category', 'body', 'ai_allowed'];

    protected $casts = ['ai_allowed' => 'boolean'];
}
