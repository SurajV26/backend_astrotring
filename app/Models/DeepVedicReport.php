<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeepVedicReport extends Model
{
    protected $fillable = ['user_id', 'slug', 'title', 'birth_snapshot', 'chart_snapshot', 'content', 'status', 'error', 'content_hi', 'hindi_status'];

    protected $casts = [
        'birth_snapshot' => 'array',
        'chart_snapshot' => 'array',
        'content' => 'array',
        'content_hi' => 'array',
    ];
}