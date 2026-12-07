<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class WalletRechargeBonus extends Model
{
    protected $fillable = ['amount', 'bonus_percent', 'is_active'];

    protected $casts = [
        'amount' => 'decimal:2',
        'bonus_percent' => 'integer',
        'is_active' => 'boolean',
    ];

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function amountSubunits(): int
    {
        return (int) round((float) $this->amount * 100);
    }

    public function bonusSubunits(): int
    {
        return intdiv($this->amountSubunits() * $this->bonus_percent, 100);
    }
}
