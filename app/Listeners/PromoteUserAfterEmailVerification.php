<?php

namespace Biigle\Listeners;

use Biigle\Enums\Role;
use Biigle\Notifications\RegistrationAccepted;
use Biigle\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\DB;

class PromoteUserAfterEmailVerification
{
    public function handle(Verified $event): void
    {
        if (config('biigle.offline_mode')) {
            return;
        }

        $user = $event->user;
        if (!$user instanceof User) {
            return;
        }

        // Use the same row lock as approval so promotion sees its persisted state.
        $promotedUser = DB::transaction(function () use ($user): ?User {
            $user = User::lockForUpdate()->find($user->getKey());
            if (
                $user
                && $user->role === Role::GUEST
                && $user->hasVerifiedEmail()
                && (!config('biigle.user_registration_confirmation') || $user->registration_approved_at)
            ) {
                $user->role = Role::EDITOR;
                $user->save();

                return $user;
            }

            return null;
        });

        if ($promotedUser && config('biigle.user_registration_confirmation')) {
            $promotedUser->notify(new RegistrationAccepted);
        }
    }
}
