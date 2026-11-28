<?php

namespace Biigle\Listeners;

use Biigle\Enums\Role;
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

        DB::transaction(function () use ($user): void {
            $user = User::whereKey($user->getKey())->lockForUpdate()->first();
            if (
                $user
                && $user->role === Role::GUEST
                && $user->hasVerifiedEmail()
                && (!config('biigle.user_registration_confirmation') || $user->registration_approved_at)
            ) {
                $user->role = Role::EDITOR;
                $user->save();
            }
        });
    }
}
