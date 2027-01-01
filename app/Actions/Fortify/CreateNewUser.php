<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Models\Member;
use App\Rules\PlainText;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function create(array $input): User
    {
        $validated = Validator::make($input, [
            'application_id' => ['required', 'integer', Rule::exists('application', 'application_id')],
            'name' => ['nullable', 'string', new PlainText, 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique(User::class),
            ],
            'password' => $this->passwordRules(),
        ])->validate();

        return DB::transaction(function () use ($validated): User {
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

            return $user;
        });
    }
}
