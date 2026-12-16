<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MarriageMatch extends Model
{
    protected $fillable = ['user_id', 'boy_user_id', 'girl_user_id', 'input_hash', 'boy_birth', 'girl_birth', 'result'];

    protected $casts = ['boy_birth' => 'array', 'girl_birth' => 'array', 'result' => 'array'];
}