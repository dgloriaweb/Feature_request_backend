<?php

namespace App\Http\Middleware;

use Illuminate\Database\QueryException;
use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HandleDynamicCors extends HandleCors
{
    public function handle($request, \Closure $next)
    {
        if ($request->is('api/*')) {
            $configuredOrigins = array_map(
                fn (string $origin): string => $this->originFromUrl($origin) ?? trim($origin),
                config('cors.allowed_origins', []),
            );
            config(['cors.allowed_origins_patterns' => []]);

            try {
                $applicationOrigins = DB::table('application')
                    ->where('status', 1)
                    ->pluck('url')
                    ->map(fn (string $url): ?string => $this->originFromUrl($url))
                    ->filter()
                    ->all();

                config([
                    'cors.allowed_origins' => array_values(array_unique([
                        ...$configuredOrigins,
                        ...$applicationOrigins,
                    ])),
                ]);
            } catch (QueryException) {
                // Keep the fixed .env origin available if the applications table
                // is not present yet or the database cannot be reached.
            }
        }

        return parent::handle($request, $next);
    }

    private function originFromUrl(string $url): ?string
    {
        $parts = parse_url(trim($url));

        if (! is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }

        $scheme = strtolower($parts['scheme']);

        if (! in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        $origin = $scheme.'://'.strtolower($parts['host']);

        if (isset($parts['port'])) {
            $origin .= ':'.$parts['port'];
        }

        return $origin;
    }
}
