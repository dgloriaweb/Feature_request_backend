<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;

class LoginAttempt extends Model
{
    // Fixed storage order for compact audit records with large IDs.
    private const MATCH_FIELDS = ['origin', 'user_agent', 'accept_language', 'platform', 'is_mobile'];

    protected $attributes = ['failed_attempts' => 0];

    protected function casts(): array
    {
        return ['failed_attempts' => 'integer', 'locked_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function encodeAssistanceDetails(array $details): string
    {
        $json = json_encode($details, JSON_THROW_ON_ERROR);
        if (strlen($json) <= 255) {
            return $json;
        }

        $details['matches'] = array_map(fn ($field) => $details['matches'][$field], self::MATCH_FIELDS);

        return json_encode($details, JSON_THROW_ON_ERROR);
    }

    public function assistanceDetails(?string $details): ?array
    {
        $result = json_decode($details ?? '', true);

        if (($result['lockout_id'] ?? null) !== $this->id) {
            return null;
        }

        $matches = $result['matches'] ?? null;
        if (is_array($matches) && array_is_list($matches) && count($matches) === count(self::MATCH_FIELDS)) {
            $result['matches'] = array_combine(self::MATCH_FIELDS, $matches);
        }

        return $result;
    }

    public function resetFailures(): void
    {
        $this->failed_attempts = 0;
        $this->locked_at = null;
        $this->saveOrFail();
    }

    public function unlock(User $account, Request $request, ?int $actor): void
    {
        $this->resetFailures();
        UserEvent::record($account, 'LOGIN_UNLOCKED', $request, $actor);
    }

    // The counter row is reused. Each lockout has its own event ID.
    public function scopeWithLockoutId(Builder $query): void
    {
        $query->addSelect(['lockout_id' => UserEvent::select('id')
            ->whereColumn('user_events.user_id', 'login_attempts.user_id')
            ->where('event_type', 'LOGIN_LOCKED')
            ->latest('id')->limit(1)]);
    }

    public function scopeLocked(Builder $query): void
    {
        $query->whereNotNull('locked_at');
    }
}
