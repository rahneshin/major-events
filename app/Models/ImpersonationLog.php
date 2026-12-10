<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ثبت هر «مشاهده‌ی فقط‌خواندنی به‌جای کاربر» توسط ادمین سیستم */
class ImpersonationLog extends Model
{
    protected $fillable = [
        'admin_id',
        'target_id',
        'ip',
        'user_agent',
        'started_at',
        'ended_at',
        'ended_reason',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_id');
    }
}
