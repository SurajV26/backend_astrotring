<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserReport extends Model
{
    protected $table = 'user_report';

    public const ACTIVE_STAGES = ['queued', 'transits', 'writing', 'translating'];

    protected $fillable = [
        'user_id', 'year', 'birth_snapshot', 'chart_snapshot', 'transit_snapshots', 'content',
        'forecast_stage', 'hindi_stage', 'content_hi',
    ];

    protected $casts = [
        'year' => 'integer',
        'birth_snapshot' => 'array',
        'chart_snapshot' => 'array',
        'transit_snapshots' => 'array',
        'content' => 'array',
        'content_hi' => 'array',
    ];
}
