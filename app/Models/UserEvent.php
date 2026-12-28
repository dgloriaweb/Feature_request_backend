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
        $event = new self;
        $event->user_id = $user->getKey();
        $event->performed_by = $actor;
        $event->event_type = $type;
        $event->details = $details;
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

        $event->save();
    }

    private static function header(Request $request, string $name, int $limit = 255): ?string
    {
        $value = trim(mb_scrub((string) $request->header($name)), " \t\n\r\0\x0B\"");

        return $value === '' ? null : Str::substr($value, 0, $limit);
    }
}
