<?php

namespace Biigle\Http\Controllers\Api;

use Biigle\Enums\Role;
use Biigle\Notifications\RegistrationAccepted;
use Biigle\Notifications\RegistrationRejected;
use Biigle\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class UserRegistrationController extends Controller
{
    /**
     * Creates a new instance.
     */
    public function __construct()
    {
        $this->middleware('can:review');
    }

    /**
     * Approves a user sign up.
     *
     * @api {get} accept-user-registration/:id Approve a user sign up
     * @apiGroup Users
     * @apiName ApproveUserSignup
     * @apiPermission admin
     * @apiDescription The approved user will be notified.
     *
     * @apiParam {Number} id The user ID.
     *
     * @param int $id User ID
     * @param Request $request
     * @return mixed
     */
    public function accept($id, Request $request)
    {
        if (!$this->isAdminConfirmationEnabled()) {
            abort(Response::HTTP_NOT_FOUND);
        }

        // Prevent a race between verification and user confirmation, otherwise a user could stay a guest and
        // be verified and confirmed
        [$user, $isPromoted] = DB::transaction(function () use ($id) {
            $user = User::where('role', Role::GUEST)
                ->lockForUpdate()
                ->findOrFail($id);
            $user->registration_approved_at = now();
            if (!$this->isEmailVerificationEnabled() || $user->hasVerifiedEmail()) {
                $user->role = Role::EDITOR;
            }
            $user->save();

            return [$user, $user->role === Role::EDITOR];
        });

        if ($isPromoted) {
            $user->notify(new RegistrationAccepted);
        }

        if (!$this->isAutomatedRequest()) {
            if ($request->user()->can('sudo')) {
                $response = redirect()->route('admin-users-show', $user->id);
            } else {
                $response = redirect()->route('home');
            }

            return $response
                ->with('messageType', 'success')
                ->with(
                    'message',
                    $isPromoted
                        ? 'The user has been accepted as editor'
                        : 'The user has been approved but must verify their email address before receiving editor access'
                );
        }
    }

    /**
     * Reject a user sign up.
     *
     * @api {get} reject-user-registration/:id Reject a user sign up
     * @apiGroup Users
     * @apiName RejectUserSignup
     * @apiPermission admin
     * @apiDescription The rejected user will be notified and deleted.
     *
     * @apiParam {Number} id The user ID.
     *
     * @param int $id
     * @param Request $request
     * @return mixed
     */
    public function reject($id, Request $request)
    {
        if (!$this->isAdminConfirmationEnabled()) {
            abort(Response::HTTP_NOT_FOUND);
        }

        $user = User::where('role', Role::GUEST)->findOrFail($id);
        $user->notifyNow(new RegistrationRejected);
        $user->delete();

        if (!$this->isAutomatedRequest()) {
            if ($request->user()->can('sudo')) {
                $response = redirect()->route('admin-users');
            } else {
                $response = redirect()->route('home');
            }

            return $response
                ->with('messageType', 'success')
                ->with('message', 'The user has been deleted');
        }
    }

    /**
     * Determines if the user registration confirmation by admins is enabled.
     *
     * @return bool
     */
    protected function isAdminConfirmationEnabled()
    {
        return config('biigle.user_registration_confirmation') && !config('biigle.offline_mode');
    }

    /**
     * Determines if email verification is enabled.
     *
     * @return bool
     */
    protected function isEmailVerificationEnabled()
    {
        return config('biigle.email_verification') && !config('biigle.offline_mode');
    }
}
