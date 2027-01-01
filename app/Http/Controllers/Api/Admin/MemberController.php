<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Member;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MemberController extends Controller
{
    /**
     * Look up a membership
     *
     * Administrators can check whether a user already belongs to an application before creating a membership.
     *
     * @group Memberships
     * @authenticated
     * @queryParam user_id integer required Target user. Example: 8
     * @queryParam application_id integer required Target application. Example: 1
     * @queryParam initiator_user_id integer If sent, must match the authenticated administrator. No-example
     * @response 200 scenario="Member found" {"member":{"member_id":7,"user_id":8,"application_id":1,"user_group_id":3}}
     * @response 200 scenario="No membership" {"member":null}
     */
    public function show(Request $request): JsonResponse
    {
        $key = $this->membershipKey($request);

        return $this->membershipResponse(Member::where($key)->first());
    }

    /**
     * Create a membership
     *
     * Administrators can assign an existing group with ID 3 or higher. A repeat request returns the existing membership unchanged.
     *
     * @group Memberships
     * @authenticated
     * @bodyParam user_id integer required Target user. Example: 8
     * @bodyParam application_id integer required Target application. Example: 1
     * @bodyParam user_group_id integer required Existing group ID of at least 3. Example: 3
     * @bodyParam initiator_user_id integer If sent, must match the authenticated administrator. No-example
     * @response 201 {"member":{"member_id":7,"user_id":8,"application_id":1,"user_group_id":3}}
     * @response 200 {"member":{"member_id":7,"user_id":8,"application_id":1,"user_group_id":3}}
     */
    public function store(Request $request): JsonResponse
    {
        $key = $this->membershipKey($request);
        $validated = $request->validate([
            'user_group_id' => ['bail', 'required', 'integer', 'min:3', Rule::exists('user_group', 'user_group_id')],
        ]);

        $member = Member::firstOrCreate($key, [
            'user_group_id' => (int) $validated['user_group_id'],
        ]);

        return $this->membershipResponse($member);
    }

    private function membershipKey(Request $request): array
    {
        $validated = $request->validate([
            'initiator_user_id' => ['sometimes', 'required', 'integer', Rule::in([$request->user()->getKey()])],
            'user_id' => ['bail', 'required', 'integer', Rule::exists('users', 'id')],
            'application_id' => ['bail', 'required', 'integer', Rule::exists('application', 'application_id')],
        ]);

        return [
            'user_id' => (int) $validated['user_id'],
            'application_id' => (int) $validated['application_id'],
        ];
    }

    private function membershipResponse(?Member $member): JsonResponse
    {
        return response()->json([
            'member' => $member?->only(['member_id', 'user_id', 'application_id', 'user_group_id']),
        ], $member?->wasRecentlyCreated ? 201 : 200)->header('Cache-Control', 'private, no-store');
    }
}
