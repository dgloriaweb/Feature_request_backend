<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\JsonResponse;
use Knuckles\Scribe\Attributes\BodyParam;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\Response;

#[Group('Auth', 'User registration and authentication.')]
class LoginController extends Controller
{
    #[Endpoint('Login', 'Authenticate a user and return an API token.')]
    #[BodyParam('email', 'string', 'User email address.', required: true, example: '{{email}}')]
    #[BodyParam('password', 'string', 'Password.', required: true, example: '{{password}}')]
    #[Response([
        'success' => true,
        'user' => [
            'id' => 1,
            'name' => 'Test User',
            'email' => 'test.user@example.com',
        ],
        'token' => '1|{token}',
    ], status: 200)]
    #[Response([
        'success' => false,
        'code' => 'login_locked',
        'message' => 'Too many failed login attempts. Please contact an administrator.',
    ], status: 429)]
    public function __invoke(LoginRequest $request): JsonResponse
    {
        return response()->json($request->authenticateForToken());
    }
}
