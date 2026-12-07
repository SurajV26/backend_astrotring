<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiChatSetting extends Model
{
    private const SETTINGS_ID = 1;

    protected $fillable = [
        'free_messages',
        'minimum_start_balance',
        'idle_timeout_seconds',
    ];

    protected $casts = [
        'free_messages' => 'integer',
        'minimum_start_balance' => 'decimal:2',
        'idle_timeout_seconds' => 'integer',
    ];

    public static function current(): self
    {
        return self::find(self::SETTINGS_ID) ?? new self([
            'free_messages' => max(0, (int) config('services.ai_chat.free_messages', 1)),
            'minimum_start_balance' => 50,
            'idle_timeout_seconds' => 180,
        ]);
    }

    public static function saveCurrent(array $attributes): void
    {
        $attributes['id'] = self::SETTINGS_ID;

        self::query()->upsert(
            [$attributes],
            ['id'],
            ['free_messages', 'minimum_start_balance', 'idle_timeout_seconds']
        );
    }
}
