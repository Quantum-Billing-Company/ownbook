<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class Members
{
    public static function moderate(User $user, string $action): string
    {
        if ($user->is_owner) {
            return __('The owner account cannot be changed here.');
        }

        switch ($action) {
            case 'block':
                $user->forceFill(['is_blocked' => true, 'remember_token' => \Illuminate\Support\Str::random(60)])->save();
                $user->visitor?->forceFill(['is_blocked' => true])->save();
                DB::table('sessions')->where('user_id', $user->id)->delete();

                return __(':name can no longer sign in, comment or like.', ['name' => $user->name]);
            case 'unblock':
                $user->forceFill(['is_blocked' => false])->save();
                $user->visitor?->forceFill(['is_blocked' => false])->save();

                return __(':name can sign in again.', ['name' => $user->name]);
            case 'reset_two_factor':
                $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null, 'two_factor_last_step' => null, 'remember_token' => \Illuminate\Support\Str::random(60)])->save();
                DB::table('sessions')->where('user_id', $user->id)->delete();

                return __(':name will set up two-factor sign-in again at their next sign-in.', ['name' => $user->name]);
            case 'delete':
                DB::table('sessions')->where('user_id', $user->id)->delete();
                $name = $user->name;
                $user->delete();

                return __('The member account of :name was deleted. Their comments stay under their name.', ['name' => $name]);
        }

        return __('Nothing changed.');
    }

    public static function summary(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'username' => $user->visitor?->username,
            'confirmed' => $user->email_verified_at !== null,
            'two_factor' => $user->hasTwoFactor(),
            'blocked' => $user->is_blocked,
            'joined' => $user->created_at?->toIso8601String(),
            'comments' => $user->visitor ? $user->visitor->comments()->count() : 0,
        ];
    }
}
