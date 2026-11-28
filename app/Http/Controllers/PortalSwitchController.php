<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\RoleRedirector;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PortalSwitchController extends Controller
{
    /**
     * Switch between portals available to the authenticated user.
     */
    public function switch(Request $request): RedirectResponse
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        // Validate the requested portal.
        $validated = $request->validate([
            'portal' => [
                'required',
                'string',
                Rule::in([
                    'supervisor',
                    'coordinator',
                    'student',
                ]),
            ],
        ]);

        $portal = $validated['portal'];

        // Require a valid, previously verified OTP session
        // where OTP is mandatory.
        if (
            $request->session()->get('otp.verified') !== true
        ) {
            return redirect()
                ->route('otp.show')
                ->withErrors([
                    'otp' => 'Please complete OTP verification before switching portals.',
                ]);
        }

        // Confirm the account is still active.
        abort_unless($user->isActive(), 403);

        // Confirm that the requested portal is authorized.
        abort_unless(
            $user->canAccessPortal($portal),
            403,
            'You are not authorized to access this portal.'
        );

        // Change only the active portal.
        // Do not log out, regenerate credentials or reset OTP.
        $request->session()->put('auth.portal', $portal);

        // Record the selected portal in the session.
        $request->session()->save();

        return redirect()->to(
            RoleRedirector::dashboardFor($user, $portal)
        )->with(
            'status',
            'You have successfully switched to the '.ucfirst($portal).' portal.'
        );
    }
}
