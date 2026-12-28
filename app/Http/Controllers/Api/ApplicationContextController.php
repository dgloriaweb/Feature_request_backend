<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Application;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ApplicationContextController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $origin = self::normalize($request->header('Origin'));

        if ($origin === 'http://localhost:5175') {
            $origin = self::normalize(config('app.frontend_app_redirect')) ?? $origin;
        }

        $application = Application::query()->get()->first(
            fn (Application $application): bool => self::normalize($application->url) === $origin
        );

        if (! $application) {
            return response()->json([
                'message' => 'The request origin is not associated with an application.',
            ], 404);
        }

        return response()->json([
            'application_id' => $application->application_id,
        ]);
    }

    private static function normalize(?string $url): ?string
    {
        if ($url === null || trim($url) === '') {
            return null;
        }

        return strtolower(rtrim(trim($url), '/'));
    }
}
