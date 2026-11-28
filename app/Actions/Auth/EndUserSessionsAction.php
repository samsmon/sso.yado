<?php

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class EndUserSessionsAction
{
    public function __construct(private readonly RevokeTokenAction $revokeTokens) {}

    /** Revokes OAuth tokens, web sessions and "remember me" cookies of a user. */
    public function execute(User $user): void
    {
        $this->revokeTokens->execute($user);
        DB::table('sessions')->where('user_id', $user->id)->delete();
        $user->forceFill(['remember_token' => Str::random(60)])->save();
    }
}
