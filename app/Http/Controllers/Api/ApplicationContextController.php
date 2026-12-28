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
        $application = Application::fromOrigin($request->header('Origin'));

        if (! $application) {
            return response()->json([
                'message' => 'The request origin is not associated with an application.',
            ], 404);
        }

        return response()->json([
            'application_id' => $application->application_id,
        ]);
    }
}
