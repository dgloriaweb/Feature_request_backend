<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class UserEvent extends Model
{
    protected function casts(): array
    {
        return ['is_mobile' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class, 'application_id');
    }

    public static function record(
        User $user,
        string $type,
        ?Request $request = null,
        ?int $actor = null,
        ?int $application = null,
        ?string $details = null,
    ): void {
        $event = self::forRequest($user, $type, $request, $application);
        $event->performed_by = $actor;
        $event->details = $details;
        $event->save();
    }

    public static function forRequest(User $user, string $type, ?Request $request, ?int $application): self
    {
        $event = new self;
        $event->user_id = $user->getKey();
        $event->event_type = $type;
        $event->application_id = $application;

        if ($request) {
            $event->ip_address = $request->ip();
            $event->origin = self::header($request, 'Origin', 512);
            $event->user_agent = self::header($request, 'User-Agent', 1024);
            $event->accept_language = self::header($request, 'Accept-Language');
            $event->platform = self::header($request, 'Sec-CH-UA-Platform');
            $event->is_mobile = match ($request->header('Sec-CH-UA-Mobile')) {
                '?0' => false,
                '?1' => true,
                default => null,
            };
        }

        return $event;
    }

    public function compareLogin(?self $login): array
    {
        $matches = [];
        foreach (['origin', 'user_agent', 'accept_language', 'platform', 'is_mobile'] as $field) {
            $matches[$field] = $this->matchesField($login, $field);
        }

        // Origin identifies the application. Only the other four fields and IP count.
        $ipMatch = $this->matchesField($login, 'ip_address');
        $signals = array_diff_key($matches, ['origin' => true]);
        $signals['ip_address'] = $ipMatch;
        $percentage = 100 * count(array_filter($signals)) / count($signals);

        return [
            'match_percentage' => $percentage,
            'recognised' => $login !== null && $percentage >= config('auth.login_assistance.unlock_threshold'),
            'matches' => $matches,
            'ip_match' => $ipMatch,
        ];
    }

    private function matchesField(?self $login, string $field): ?bool
    {
        if ($login?->{$field} === null || $this->{$field} === null) {
            return null;
        }

        return $this->{$field} === $login->{$field};
    }

    private static function header(Request $request, string $name, int $limit = 255): ?string
    {
        $value = trim(mb_scrub((string) $request->header($name)), " \t\n\r\0\x0B\"");

        return $value === '' ? null : Str::substr($value, 0, $limit);
    }
}
