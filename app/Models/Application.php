<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Application extends Model
{
    protected $table = 'application';

    protected $primaryKey = 'application_id';

    public function members(): HasMany
    {
        return $this->hasMany(Member::class, 'application_id');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(Entry::class, 'application_id');
    }

    public static function fromOrigin(?string $origin): ?self
    {
        $origin = self::normalize($origin);

        if ($origin === 'http://localhost:5175') {
            $origin = self::normalize(config('app.frontend_app_redirect')) ?? $origin;
        }

        if ($origin === null) {
            return null;
        }

        return self::query()->get(['application_id', 'url'])->first(
            fn (Application $application): bool => self::normalize($application->url) === $origin
        );
    }

    private static function normalize(?string $url): ?string
    {
        if ($url === null || trim($url) === '') {
            return null;
        }

        return strtolower(rtrim(trim($url), '/'));
    }
}
