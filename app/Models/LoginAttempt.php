<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LoginAttempt extends Model
{
    protected $attributes = ['failed_attempts' => 0];

    protected function casts(): array
    {
        return ['failed_attempts' => 'integer', 'locked_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeLocked(Builder $query): void
    {
        $query->whereNotNull('locked_at');
    }
}
