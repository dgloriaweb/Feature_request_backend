<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Rules\PlainText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Knuckles\Scribe\Attributes\Authenticated;
use Knuckles\Scribe\Attributes\BodyParam;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\Response;

#[Group('Auth', 'User registration and authentication.')]
#[Authenticated]
class MeController extends Controller
{
    #[Endpoint('Current user', 'Return the authenticated user.')]
    #[Response(['id' => 1, 'name' => 'Test User', 'email' => 'test.user@example.com'], status: 200)]
    public function __invoke(Request $request): JsonResponse
    {
        return response()->json($request->user()->only(['id', 'name', 'email']));
    }

    /**
     * @queryParam application_id integer required Current application. Example: 2
     */
    #[Endpoint('Check administrator access')]
    #[Response(['success' => true, 'is_admin' => false], status: 200)]
    public function adminAccess(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'application_id' => ['required', 'integer', 'exists:application,application_id'],
        ]);

        return response()->json([
            'success' => true,
            'is_admin' => $request->user()->can('is-admin-for-application', (int) $validated['application_id']),
        ])->header('Cache-Control', 'private, no-store');
    }

    #[Endpoint('Current username', 'Return the authenticated user ID and display name for the username form.')]
    #[Response(['id' => 1, 'name' => 'Test User'], status: 200)]
    public function name(Request $request): JsonResponse
    {
        return response()->json($request->user()->only(['id', 'name']))
            ->header('Cache-Control', 'private, no-store');
    }

    #[Endpoint('Update username', 'Change the authenticated user’s display name.')]
    #[BodyParam('name', 'string', 'Display name, up to 255 characters.', required: true, example: 'Márk Nagyi')]
    #[BodyParam('id', 'integer', 'If provided, must match the authenticated user.', required: false, example: 2)]
    #[Response(['id' => 2, 'name' => 'Márk Nagyi'], status: 200)]
    public function updateName(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'id' => ['sometimes', 'integer', Rule::in([$user->getKey()])],
            'name' => ['required', 'string', new PlainText, 'max:255'],
        ]);

        $user->name = $validated['name'];
        if ($user->isDirty('name')) {
            $user->saveOrFail();
        }

        return $this->name($request);
    }
}

