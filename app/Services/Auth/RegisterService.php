<?php

namespace App\Services\Auth;

use App\Models\Role;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class RegisterService
{
    public function register(array $data): User
    {
        $defaultRole = Role::where('slug', 'user')->firstOrFail();

        $user = User::create([
            'name' => filled($data['name'] ?? null) ? $data['name'] : $data['username'],
            'username' => $data['username'],
            'email' => $data['email'],
            'password' => $data['password'],
            'role_id' => $defaultRole->id,
            'is_active' => true,
        ]);

        // The account already exists here; a mail outage must not turn this into a 500.
        // The user can ask for the link again from the verification page.
        rescue(fn () => $user->sendEmailVerificationNotification());

        return $user;
    }
}
