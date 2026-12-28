<?php

namespace App\Auth;

use Illuminate\Auth\EloquentUserProvider;

class AccountUserProvider extends EloquentUserProvider
{
    public function retrieveById($identifier)
    {
        $user = parent::retrieveById($identifier);

        return $user?->is_active ? $user : null;
    }

    public function retrieveByToken($identifier, #[\SensitiveParameter] $token)
    {
        $user = parent::retrieveByToken($identifier, $token);

        return $user?->is_active ? $user : null;
    }
}
