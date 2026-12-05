<?php

namespace App\Http\Controllers\Api\Statuses;

use App\Http\Controllers\Controller;
use App\Models\Status;
use Illuminate\Http\JsonResponse;

class ListStatusesController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json(Status::query()
            ->orderBy('status_id')
            ->get());
    }
}
