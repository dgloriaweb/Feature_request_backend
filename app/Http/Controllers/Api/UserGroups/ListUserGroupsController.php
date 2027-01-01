<?php

namespace App\Http\Controllers\Api\UserGroups;

use App\Http\Controllers\Controller;
use App\Models\UserGroup;
use Illuminate\Http\JsonResponse;

class ListUserGroupsController extends Controller
{
    /**
     * List user groups
     *
     * @group Reference data
     * @responseFile docs/examples/user-groups.json
     */
    public function __invoke(): JsonResponse
    {
        return response()->json(UserGroup::query()
            ->orderBy('user_group_id')
            ->get());
    }
}
