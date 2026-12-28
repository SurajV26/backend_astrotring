<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReportPricing extends Model
{
    protected $table = 'report_pricing';

    protected $fillable = ['name', 'slug', 'price', 'status'];

    protected $casts = ['price' => 'decimal:2', 'status' => 'boolean'];
}
