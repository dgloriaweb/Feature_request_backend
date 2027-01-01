<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Models\User;
use App\Models\UserEvent;
use App\Rules\PlainText;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;

class RegisteredUserController extends Controller
{
    /**
     * Handle an incoming registration request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): Response
    {
        $validated = $request->validate([
            'application_id' => ['required', 'integer', Rule::exists('application', 'application_id')],
            'name' => ['nullable', 'string', new PlainText, 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $user = DB::transaction(function () use ($validated, $request): User {
            $user = User::create([
                'name' => $validated['name'] ?? '',
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
            ]);

            Member::create([
                'user_id' => $user->id,
                'application_id' => $validated['application_id'],
                'user_group_id' => 4,
            ]);

            UserEvent::record($user, 'CREATE', $request, actor: $user->id, application: (int) $validated['application_id']);

            return $user;
        });

        event(new Registered($user));

        Auth::login($user);

        return response()->noContent();
    }
}
