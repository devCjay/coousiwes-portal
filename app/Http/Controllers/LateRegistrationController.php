<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreLateRegistrationRequest;
use App\Models\AppSetting;
use App\Models\LateRegistration;
use App\Support\AjaxResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class LateRegistrationController extends Controller
{
    public function create(): View
    {
        abort_unless($this->enabled(), 404);

        return view('pages.late-registration');
    }

    public function store(StoreLateRegistrationRequest $request): RedirectResponse
    {
        abort_unless($this->enabled(), 404);

        $data = $request->validated();
        $data['payment_receipt_path'] = $request->file('payment_receipt')->store('late-registration/receipts', 'public');
        unset($data['payment_receipt']);
        LateRegistration::query()->create($data);

        return back()->with('status', 'Your late registration has been submitted and is awaiting payment verification.');
    }

    private function enabled(): bool
    {
        return filter_var(AppSetting::value('late_registration.enabled', false), FILTER_VALIDATE_BOOLEAN);
    }
}
