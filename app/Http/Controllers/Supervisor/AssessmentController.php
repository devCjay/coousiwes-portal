<?php

namespace App\Http\Controllers\Supervisor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Supervisor\StoreAssessmentRequest;
use App\Models\Assessment;
use App\Models\AssessmentRubricItem;
use App\Models\Student;
use App\Services\AssessmentService;
use App\Services\AuditLogger;
use App\Support\AjaxResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AssessmentController extends Controller
{
    public function index(Request $request): View
    {
        $supervisor = $request->user()?->supervisor;
        abort_unless($supervisor !== null, 403);

        $rubricItems = AssessmentRubricItem::query()->where('is_active', true)->orderBy('sort_order')->get();

        return view('pages.supervisor.assessments', [
            'supervisor' => $supervisor,
            'assignments' => $supervisor->activeAssignments()
                ->with(['student.user', 'student.department', 'student.academicLevel', 'assessment.scores.rubricItem'])
                ->latest('assigned_at')
                ->get(),
            'rubricItems' => $rubricItems,
            'assessments' => Assessment::query()
                ->where('supervisor_id', $supervisor->id)
                ->with(['student.user', 'scores.rubricItem'])
                ->latest('submitted_at')
                ->get(),
        ]);
    }

    public function store(StoreAssessmentRequest $request, AssessmentService $assessmentService, AuditLogger $auditLogger): JsonResponse|RedirectResponse
    {
        $supervisor = $request->user()?->supervisor;
        abort_unless($supervisor !== null, 403);

        $student = Student::query()->with('user')->findOrFail((int) $request->validated('student_id'));
        $isAppealReview = Assessment::query()
            ->where('supervisor_id', $supervisor->id)
            ->where('student_id', $student->id)
            ->where('status', Assessment::STATUS_REVIEW_REQUESTED)
            ->exists();

        try {
            $assessment = $assessmentService->submit(
                $supervisor,
                $student,
                $request->validated('scores'),
                (string) $request->validated('feedback'),
            );
        } catch (\RuntimeException $exception) {
            return AjaxResponse::error($request, $exception->getMessage(), key: 'assessment');
        }

        $auditLogger->record($isAppealReview ? 'assessments.appeal_reviewed' : 'assessments.submitted', $request->user(), $request, $assessment, [
            'student_id' => $student->id,
            'score' => $assessment->total_score,
            'max_score' => $assessment->max_score,
        ]);

        $message = $isAppealReview ? 'Appeal review completed and the grade was updated.' : 'Assessment submitted.';

        return AjaxResponse::success($request, $message, reload: true);
    }
}
