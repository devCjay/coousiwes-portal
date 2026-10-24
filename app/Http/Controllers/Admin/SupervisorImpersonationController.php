<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Supervisor;
use App\Services\AuditLogger;
use App\Support\PortalPermission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SupervisorImpersonationController extends Controller
{
    public function __invoke(Request $request, Supervisor $supervisor, AuditLogger $auditLogger): RedirectResponse
    {
        $admin = Auth::guard('admin')->user();

        abort_unless(
            PortalPermission::isRootAdmin($admin)
                || PortalPermission::userHas($admin, 'supervisors.impersonate'),
            403,
        );

        abort_unless($supervisor->status === Supervisor::STATUS_ACTIVE && $supervisor->user, 422, 'This supervisor account is not available.');

        Auth::guard('web')->logout();
        Auth::guard('web')->login($supervisor->user);

        $request->session()->put([
            'otp.verified' => true,
            'admin.impersonating_admin_id' => $admin->getKey(),
            'admin.impersonating_supervisor_id' => $supervisor->id,
        ]);

        $auditLogger->record('supervisors.impersonated', $admin, $request, $supervisor, [
            'supervisor_user_id' => $supervisor->user->id,
        ]);

        return redirect()->route('supervisor.dashboard');
    }
}
