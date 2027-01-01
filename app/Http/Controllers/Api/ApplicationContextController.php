<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Application;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ApplicationContextController extends Controller
{
    /**
     * Resolve the current application
     *
     * Send the frontend origin including its scheme and port. Browsers set the Origin header automatically.
     *
     * @group System
     * @header Origin http://localhost:5175
     * @response 200 {"application_id":1}
     * @response 500 {"message":"Application error. Please contact the administrators."}
     */
    public function __invoke(Request $request): JsonResponse
    {
        try {
            $application = Application::fromOrigin($request->header('Origin'));
        } catch (QueryException $exception) {
            report($exception);
            $application = null;
        }

        if (! $application) {
            return response()->json([
                'message' => 'Application error. Please contact the administrators.',
            ], 500);
        }

        return response()->json([
            'application_id' => $application->application_id,
        ]);
    }
}
