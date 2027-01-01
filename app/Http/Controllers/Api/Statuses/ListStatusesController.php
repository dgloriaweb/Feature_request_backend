<?php

namespace App\Http\Controllers\Api\Statuses;

use App\Http\Controllers\Controller;
use App\Models\Status;
use Illuminate\Http\JsonResponse;

class ListStatusesController extends Controller
{
    /**
     * List feedback statuses
     *
     * The seeded IDs are 0 awaiting approval, 1 open for voting, 2 under review, 3 planned, 4 in progress, 5 merged and 6 rejected.
     *
     * @group Reference data
     * @responseFile docs/examples/statuses.json
     */
    public function __invoke(): JsonResponse
    {
        return response()->json(Status::query()
            ->orderBy('status_id')
            ->get());
    }
}
