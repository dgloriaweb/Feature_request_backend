<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;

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

    public function assistanceDetails(?string $details): ?array
    {
        $result = json_decode($details ?? '', true);

        return ($result['lockout_id'] ?? null) === $this->id ? $result : null;
    }

    public function unlock(User $account, Request $request, ?int $actor): void
    {
        $this->delete();
        UserEvent::record($account, 'LOGIN_UNLOCKED', $request, $actor);
    }

    public function scopeLocked(Builder $query): void
    {
        $query->whereNotNull('locked_at');
    }
}
