<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Knuckles\Scribe\Attributes\Authenticated;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\Response;

#[Group('Auth', 'User registration and authentication.')]
#[Authenticated]
class LogoutController extends Controller
{
    #[Endpoint('Logout', 'Revoke the current API token.')]
    #[Response(['success' => true], status: 200)]
    public function __invoke(Request $request): JsonResponse
    {
        $access_token = $request->user()?->currentAccessToken();

        if ($access_token) {
            $access_token->delete();
        }

        return response()->json([
            'success' => true,
        ]);
    }
}

