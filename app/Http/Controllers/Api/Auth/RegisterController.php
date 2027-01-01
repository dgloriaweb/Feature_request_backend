<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Models\User;
use App\Models\UserEvent;
use App\Rules\PlainText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules;
use Knuckles\Scribe\Attributes\BodyParam;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\Response;

#[Group('Auth', 'User registration and authentication.')]
class RegisterController extends Controller
{
    #[Endpoint('Register', 'Create a user and return an API token.')]
    #[BodyParam('name', 'string', 'Optional user name.', required: false, example: '')]
    #[BodyParam('email', 'string', 'User email address.', required: true, example: '{{email}}')]
    #[BodyParam('application_id', 'integer', 'Application to join.', required: true, example: 1)]
    #[BodyParam('password', 'string', 'Password.', required: true, example: '{{password}}')]
    #[BodyParam('password_confirmation', 'string', 'Must match password.', required: true, example: '{{password}}')]
    #[Response([
        'success' => true,
        'user' => [
            'id' => 1,
            'name' => 'Test User',
            'email' => 'test.user@example.com',
        ],
        'token' => '1|{token}',
    ], status: 201)]
    public function __invoke(Request $request): JsonResponse
    {
        $validated_data = $request->validate([
            'name' => ['nullable', 'string', new PlainText, 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'application_id' => ['required', 'integer', Rule::exists('application', 'application_id')],
        ]);

        [$user, $token] = DB::transaction(function () use ($validated_data, $request): array {
            $user = User::create([
                'name' => $validated_data['name'] ?? '',
                'email' => $validated_data['email'],
                'password' => Hash::make($validated_data['password']),
            ]);

            Member::create([
                'user_id' => $user->id,
                'application_id' => $validated_data['application_id'],
                'user_group_id' => 4,
            ]);

            UserEvent::record($user, 'CREATE', $request, actor: $user->id, application: (int) $validated_data['application_id']);

            return [$user, $user->createToken('api')->plainTextToken];
        });

        return response()->json([
            'success' => true,
            'user' => $user->only(['id', 'name', 'email']),
            'token' => $token,
        ], 201);
    }
}

