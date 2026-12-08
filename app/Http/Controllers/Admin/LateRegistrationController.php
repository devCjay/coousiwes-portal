<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\LateRegistration;
use App\Models\Payment;
use App\Models\User;
use App\Services\StudentManager;
use App\Services\TicketService;
use App\Support\AjaxResponse;
use App\Support\PaymentSettings;
use App\Notifications\LateRegistrationApprovedNotification;
use App\Notifications\LateRegistrationRejectedNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class LateRegistrationController extends Controller
{
    public function __construct(
        private readonly StudentManager $studentManager,
        private readonly TicketService $ticketService,
    ) {}

    public function index(Request $request): View
    {
        $this->guardEnabled();
        abort_unless($request->user()?->can('late-registrations.view'), 403);

        $registrations = LateRegistration::query()
            ->when($request->filled('search'), function ($query) use ($request): void {
                $term = $request->string('search')->toString();
                $query->where(fn ($inner) => $inner
                    ->where('reg_no', 'like', "%{$term}%")
                    ->orWhere('email', 'like', "%{$term}%")
                    ->orWhere('surname', 'like', "%{$term}%")
                    ->orWhere('first_name', 'like', "%{$term}%")
                    ->orWhere('last_name', 'like', "%{$term}%"));
            })
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')->toString()))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('pages.admin.late-registrations', [
            'registrations' => $registrations,
            'pendingCount' => LateRegistration::query()->where('status', LateRegistration::STATUS_PENDING)->count(),
        ]);
    }

    public function approve(Request $request, LateRegistration $lateRegistration): JsonResponse|RedirectResponse
    {
        $this->guardEnabled();
        abort_unless($request->user()?->can('late-registrations.approve'), 403);
        abort_if($lateRegistration->status !== LateRegistration::STATUS_PENDING, 422, 'This registration has already been reviewed.');

        if (User::query()->where('email', $lateRegistration->email)->exists()) {
            return AjaxResponse::error($request, 'Email already exists. Use a different email address.', key: 'email');
        }

        $student = DB::transaction(function () use ($lateRegistration, $request) {
            $student = $this->studentManager->create([
                'name' => $lateRegistration->applicantName(),
                'email' => $lateRegistration->email,
                'matric_no' => $lateRegistration->reg_no,
                'activation_status' => 'inactive',
            ]);
            $this->ticketService->generateFreshFor($student, $request->user());
            $student->payments()->create([
                'purpose' => Payment::PURPOSE_WORKSHOP_FEE,
                'provider' => 'manual',
                'reference' => 'LATE-REG-WORKSHOP-'.$lateRegistration->id,
                'amount' => max(0, PaymentSettings::workshopAmount()),
                'currency' => PaymentSettings::currency(),
                'status' => Payment::STATUS_SUCCESSFUL,
                'provider_status' => 'late_registration_approved',
                'verified_at' => now(),
                'paid_at' => now(),
            ]);
            $lateRegistration->update([
                'status' => LateRegistration::STATUS_APPROVED,
                'student_id' => $student->id,
                'reviewed_by_admin_id' => $request->user()->id,
                'reviewed_at' => now(),
            ]);

            return $student;
        });

        $student->user?->notify(new LateRegistrationApprovedNotification($student->matric_no));

        return AjaxResponse::success($request, 'Late registration approved and student account created.');
    }

    public function reject(Request $request, LateRegistration $lateRegistration): JsonResponse|RedirectResponse
    {
        $this->guardEnabled();
        abort_unless($request->user()?->can('late-registrations.reject'), 403);
        abort_if($lateRegistration->status !== LateRegistration::STATUS_PENDING, 422, 'This registration has already been reviewed.');

        $name = $lateRegistration->applicantName();
        $email = $lateRegistration->email;
        $path = $lateRegistration->payment_receipt_path;
        $lateRegistration->delete();
        Storage::disk('public')->delete($path);
        Notification::route('mail', $email)->notify(new LateRegistrationRejectedNotification($name));

        return AjaxResponse::success($request, 'Late registration rejected and deleted.');
    }

    public function receipt(Request $request, LateRegistration $lateRegistration): Response
    {
        abort_unless($request->user()?->can('late-registrations.view'), 403);
        abort_unless(Storage::disk('public')->exists($lateRegistration->payment_receipt_path), 404);

        $disk = Storage::disk('public');
        $mimeType = $disk->mimeType($lateRegistration->payment_receipt_path) ?: 'application/octet-stream';
        $absolutePath = method_exists($disk, 'path') ? $disk->path($lateRegistration->payment_receipt_path) : null;

        if ($absolutePath && is_file($absolutePath)) {
            return response()->file($absolutePath, [
                'Content-Type' => $mimeType,
                'Content-Disposition' => 'inline; filename="payment-receipt-'.$lateRegistration->reg_no.'"',
            ]);
        }

        return response($disk->get($lateRegistration->payment_receipt_path), 200, [
            'Content-Type' => $mimeType,
            'Content-Disposition' => 'inline; filename="payment-receipt-'.$lateRegistration->reg_no.'"',
        ]);
    }

    private function guardEnabled(): void
    {
        abort_unless(filter_var(AppSetting::value('late_registration.enabled', false), FILTER_VALIDATE_BOOLEAN), 404);
    }
}
