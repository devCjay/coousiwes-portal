<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Models\AppSetting;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SupervisorController extends Controller
{
    public function index(Request $request): View
    {
        $student = $request->user()?->student;
        abort_unless($student instanceof Student, 403);

        return view('pages.student.supervisor', [
            'student' => $student->load('activeSupervisorAssignment.supervisor.user'),
            'showSupervisors' => filter_var(AppSetting::value('student.show_supervisors', false), FILTER_VALIDATE_BOOLEAN),
        ]);
    }
}
