@php
    $navigation = [
        ['label' => 'Dashboard', 'href' => route('admin.dashboard'), 'icon' => 'D'],
        ['label' => 'Generate List', 'href' => route('admin.generate-list.index'), 'icon' => 'file-text'],
        ['label' => 'Students Records', 'href' => route('admin.students.records'), 'active' => true, 'icon' => 'database'],
        ['label' => 'Students', 'href' => route('admin.students.index'), 'icon' => 'S'],
        ['label' => 'Reports', 'href' => route('admin.reports.index'), 'icon' => 'R'],
        ['label' => 'Rubric', 'href' => route('admin.assessments.rubric.index'), 'icon' => 'A'],
        ['label' => 'Academics', 'href' => route('admin.academics.index'), 'icon' => 'A'],
        ['label' => 'Settings', 'href' => route('admin.settings.index'), 'icon' => 'G'],
    ];

    $value = fn (string $key): string => (string) request($key, '');
    $can = fn (string $permission): bool => \App\Support\PortalPermission::userHas(auth('admin')->user(), $permission);
    $initials = fn ($student): string => collect(explode(' ', trim($student->user?->name ?? '')))
        ->filter()
        ->take(2)
        ->map(fn ($part) => strtoupper(substr($part, 0, 1)))
        ->join('') ?: 'ST';
    $location = function ($student): string {
        $placement = $student->placement;

        return $placement
            ? collect([$placement->company_name, $placement->company_lga, $placement->company_state])->filter()->implode(', ')
            : 'N/A';
    };
    $supervisorName = fn ($student): string => $student->activeSupervisorAssignment?->supervisor?->user?->name ?? 'Unassigned';
@endphp

<x-layouts.app-shell title="Students Records" role="Admin" :navigation="$navigation">
    <div class="space-y-6">
        <header class="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.16em] text-brand-600 dark:text-brand-300">Admin intelligence</p>
                <h1 class="mt-1 text-2xl font-bold text-[var(--text-strong)]">Students Records</h1>
                <p class="mt-1 max-w-3xl text-sm leading-6 text-[var(--text-soft)]">Search and review student identity, academic, placement, and supervisor assignment records from one workspace.</p>
            </div>
            <x-ui.button href="{{ route('admin.students.index') }}" variant="secondary" icon="users">Manage Students</x-ui.button>
        </header>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <x-ui.stat-card label="Matched Students" :value="number_format($matchedCount)" meta="Current filters" icon="users" />
            <x-ui.stat-card label="With Placement" :value="number_format($placementCount)" meta="Placement records" tone="cyan" icon="briefcase" />
            <x-ui.stat-card label="Assigned Supervisor" :value="number_format($assignmentCount)" meta="Active assignments" tone="amber" icon="user-check" />
            <x-ui.stat-card label="Without Placement" :value="number_format(max(0, $matchedCount - $placementCount))" meta="Needs placement" tone="rose" icon="alert-triangle" />
        </div>

        <x-ui.card title="Advanced Filters" description="Use one or more filters. Leave a field empty to include all matching students.">
            <form method="GET" action="{{ route('admin.students.records') }}" data-ajax="false" class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                <label class="block">
                    <span class="siwes-form-label">Student name</span>
                    <input class="siwes-form-control" type="search" name="name" value="{{ $value('name') }}" placeholder="Search by name">
                </label>
                <label class="block">
                    <span class="siwes-form-label">Phone number</span>
                    <input class="siwes-form-control" type="search" name="phone" value="{{ $value('phone') }}" placeholder="Search phone number">
                </label>
                <label class="block">
                    <span class="siwes-form-label">Email address</span>
                    <input class="siwes-form-control" type="search" name="email" value="{{ $value('email') }}" placeholder="Search email address">
                </label>
                <label class="block">
                    <span class="siwes-form-label">Reg No / Matric Number</span>
                    <input class="siwes-form-control" type="search" name="matric_no" value="{{ $value('matric_no') }}" placeholder="Search registration number">
                </label>

                <label class="block">
                    <span class="siwes-form-label">Placement</span>
                    <select class="siwes-form-control" name="placement">
                        <option value="">All students</option>
                        <option value="with" @selected($value('placement') === 'with')>With placement</option>
                        <option value="without" @selected($value('placement') === 'without')>Without placement</option>
                    </select>
                </label>
                <label class="block">
                    <span class="siwes-form-label">Supervisor assignment</span>
                    <select class="siwes-form-control" name="assignment">
                        <option value="">All assignments</option>
                        <option value="assigned" @selected($value('assignment') === 'assigned')>Assigned</option>
                        <option value="unassigned" @selected($value('assignment') === 'unassigned')>Unassigned</option>
                    </select>
                </label>
                <label class="block">
                    <span class="siwes-form-label">Assessment status</span>
                    <select class="siwes-form-control" name="assessment_status">
                        <option value="" @selected($value('assessment_status') === '')>All students ({{ number_format($gradedCount + $ungradedCount) }})</option>
                        <option value="graded" @selected($value('assessment_status') === 'graded')>Graded students ({{ number_format($gradedCount) }})</option>
                        <option value="ungraded" @selected($value('assessment_status') === 'ungraded')>Ungraded students ({{ number_format($ungradedCount) }})</option>
                    </select>
                </label>
                <label class="block">
                    <span class="siwes-form-label">Faculty</span>
                    <select class="siwes-form-control" name="faculty_id">
                        <option value="">All faculties</option>
                        @foreach ($faculties as $faculty)
                            <option value="{{ $faculty->id }}" @selected($value('faculty_id') === (string) $faculty->id)>{{ $faculty->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block">
                    <span class="siwes-form-label">Department</span>
                    <select class="siwes-form-control" name="department_id">
                        <option value="">All departments</option>
                        @foreach ($departments as $department)
                            <option value="{{ $department->id }}" @selected($value('department_id') === (string) $department->id)>{{ $department->name }}{{ $department->faculty ? ' - '.$department->faculty->name : '' }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block">
                    <span class="siwes-form-label">Level</span>
                    <select class="siwes-form-control" name="academic_level_id">
                        <option value="">All levels</option>
                        @foreach ($levels as $level)
                            <option value="{{ $level->id }}" @selected($value('academic_level_id') === (string) $level->id)>{{ $level->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block">
                    <span class="siwes-form-label">Academic session</span>
                    <select class="siwes-form-control" name="academic_session_id">
                        <option value="">All sessions</option>
                        @foreach ($sessions as $session)
                            <option value="{{ $session->id }}" @selected($value('academic_session_id') === (string) $session->id)>{{ $session->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block">
                    <span class="siwes-form-label">Placement state</span>
                    <select class="siwes-form-control" name="company_state">
                        <option value="">All states</option>
                        @foreach ($states as $state)
                            <option value="{{ $state }}" @selected($value('company_state') === (string) $state)>{{ $state }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block">
                    <span class="siwes-form-label">Placement LGA</span>
                    <select class="siwes-form-control" name="company_lga">
                        <option value="">All local governments</option>
                        @foreach ($lgas as $lga)
                            <option value="{{ $lga }}" @selected($value('company_lga') === (string) $lga)>{{ $lga }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block md:col-span-2 xl:col-span-2">
                    <span class="siwes-form-label">Placement company</span>
                    <input class="siwes-form-control" type="search" name="company_name" value="{{ $value('company_name') }}" placeholder="Search company name">
                </label>

                <div class="flex flex-wrap items-end gap-2 md:col-span-2 xl:col-span-2 xl:justify-end">
                    <x-ui.button type="submit" icon="filter">Apply Filters</x-ui.button>
                    <x-ui.button href="{{ route('admin.students.records') }}" variant="secondary" icon="refresh-cw">Clear</x-ui.button>
                </div>
            </form>
        </x-ui.card>

        <x-ui.card title="Student Records" :description="'Showing '.$students->firstItem().'–'.$students->lastItem().' of '.number_format($students->total()).' matched records.'">
            @if ($can('supervisors.assign'))
                <div class="mb-4 flex flex-col gap-3 rounded-xl border border-brand-200 bg-brand-50 p-3 dark:border-brand-400/30 dark:bg-brand-400/10 sm:flex-row sm:items-center sm:justify-between">
                    <p class="text-sm text-[var(--text-soft)]">Select students from this result set to assign or reassign them to a supervisor. Students must have placement details.</p>
                    <x-ui.button type="button" icon="user-check" data-selection-modal-target="#assign-selected-supervisor-modal" data-selection-checkbox="[data-student-record-checkbox]" data-selection-form="#assign-selected-supervisor-form" data-selection-input-container="#selected-student-inputs" data-selection-count="#selected-student-count">Assign Supervisor</x-ui.button>
                </div>
            @endif
            <div class="overflow-x-auto rounded-xl border border-[var(--line)]">
                <table class="min-w-[1160px] w-full text-left text-sm">
                    <thead class="bg-[var(--surface-muted)] text-xs uppercase tracking-wide text-[var(--text-soft)]">
                        <tr>
                            @if ($can('supervisors.assign'))
                                <th class="w-12 px-4 py-3"><input type="checkbox" data-check-all="[data-student-record-checkbox]" aria-label="Select all visible student records"></th>
                            @endif
                            <th class="px-4 py-3">No.</th>
                            <th class="px-4 py-3">Student</th>
                            <th class="px-4 py-3">Reg No</th>
                            <th class="px-4 py-3">Phone / Email</th>
                            <th class="px-4 py-3">Faculty / Department</th>
                            <th class="px-4 py-3">Placement</th>
                            <th class="px-4 py-3">Location</th>
                            <th class="px-4 py-3">Supervisor</th>
                            @if (($can('supervisors.assign') && $value('assessment_status') === 'ungraded') || ($can('assessments.view') && $value('assessment_status') === 'graded'))
                                <th class="px-4 py-3">Action</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[var(--line)]">
                        @forelse ($students as $student)
                            @php($latestAssessment = $student->assessments->first())
                            <tr class="align-top text-[var(--text-strong)] hover:bg-[var(--surface-muted)]">
                                @if ($can('supervisors.assign'))
                                    <td class="px-4 py-4"><input type="checkbox" value="{{ $student->id }}" data-student-record-checkbox aria-label="Select {{ $student->user?->name ?? $student->matric_no }}"></td>
                                @endif
                                <td class="whitespace-nowrap px-4 py-4 text-[var(--text-soft)]">{{ ($students->firstItem() ?? 1) + $loop->index }}</td>
                                <td class="px-4 py-4">
                                    <a href="{{ route('admin.students.show', $student) }}" class="flex min-w-[190px] items-center gap-3 font-semibold text-brand-700 hover:underline dark:text-brand-200">
                                        @php($profilePhotoDataUri = $student->user?->profilePhotoDataUri())
                                        <span class="relative grid size-9 shrink-0 place-items-center overflow-hidden rounded-full bg-brand-600 text-xs font-bold text-white ring-1 ring-[var(--line)]">
                                            <span>{{ $initials($student) }}</span>
                                            @if ($profilePhotoDataUri)
                                                <img src="{{ $profilePhotoDataUri }}" alt="" class="absolute inset-0 h-full w-full object-cover">
                                            @endif
                                        </span>
                                        <span>{{ $student->user?->name ?? 'N/A' }}</span>
                                    </a>
                                </td>
                                <td class="whitespace-nowrap px-4 py-4 font-semibold">{{ $student->matric_no ?: 'N/A' }}</td>
                                <td class="px-4 py-4 text-[var(--text-soft)]"><div>{{ $student->user?->phone ?: 'N/A' }}</div><div class="mt-1 break-all text-xs">{{ $student->user?->email ?: 'N/A' }}</div></td>
                                <td class="px-4 py-4"><div>{{ $student->faculty?->name ?? 'N/A' }}</div><div class="mt-1 text-xs text-[var(--text-soft)]">{{ $student->department?->name ?? 'N/A' }}</div></td>
                                <td class="px-4 py-4"><span class="inline-flex rounded-full px-2.5 py-1 text-xs font-bold {{ $student->placement ? 'bg-brand-100 text-brand-800 dark:bg-brand-400/20 dark:text-brand-200' : 'bg-amber-100 text-amber-800 dark:bg-amber-400/20 dark:text-amber-200' }}">{{ $student->placement ? 'With placement' : 'Without placement' }}</span></td>
                                <td class="max-w-[240px] px-4 py-4 text-[var(--text-soft)]">{{ $location($student) }}</td>
                                <td class="px-4 py-4">{{ $supervisorName($student) }}</td>
                                @if ($can('supervisors.assign') && $value('assessment_status') === 'ungraded')
                                    <td class="whitespace-nowrap px-4 py-4">
                                        <x-ui.button
                                            type="button"
                                            variant="secondary"
                                            class="px-3 py-2 text-xs"
                                            data-selection-modal-target="#assign-selected-supervisor-modal"
                                            data-selection-student-id="{{ $student->id }}"
                                            data-selection-input-container="#selected-student-inputs"
                                            data-selection-count="#selected-student-count"
                                        >Reassign Supervisor</x-ui.button>
                                    </td>
                                @elseif ($can('assessments.view') && $value('assessment_status') === 'graded')
                                    <td class="whitespace-nowrap px-4 py-4">
                                        @if ($latestAssessment?->status === \App\Models\Assessment::STATUS_REVIEW_REQUESTED)
                                            <span class="inline-flex rounded-full bg-amber-100 px-2.5 py-1 text-xs font-bold text-amber-800 dark:bg-amber-400/20 dark:text-amber-200">Review requested</span>
                                        @else
                                            <x-ui.button
                                                type="button"
                                                variant="secondary"
                                                class="px-3 py-2 text-xs"
                                                data-modal-target="#appeal-assessment-modal"
                                                data-assessment-appeal
                                                data-appeal-url="{{ route('admin.students.assessment-appeal', $student) }}"
                                                data-student-name="{{ $student->user?->name ?? $student->matric_no }}"
                                            >Appeal</x-ui.button>
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="{{ (($can('supervisors.assign') || $can('assessments.view')) ? 9 : 8) + (($can('supervisors.assign') && $value('assessment_status') === 'ungraded') || ($can('assessments.view') && $value('assessment_status') === 'graded') ? 1 : 0) }}" class="px-4 py-12 text-center text-sm text-[var(--text-soft)]">No student records match the selected filters.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($students->hasPages())
                <div class="mt-5">{{ $students->links() }}</div>
            @endif
        </x-ui.card>
    </div>

    @if ($can('supervisors.assign'))
        <x-ui.modal id="assign-selected-supervisor-modal" title="Assign Supervisor" class="w-[min(38rem,calc(100vw-2rem))]">
            <form id="assign-selected-supervisor-form" method="POST" action="{{ route('admin.supervisor-assignments.selected') }}" class="grid gap-4">
                @csrf
                <div id="selected-student-inputs"></div>
                <div class="rounded-xl border border-brand-200 bg-brand-50 p-4 text-sm text-brand-900 dark:border-brand-400/30 dark:bg-brand-400/10 dark:text-brand-100">
                    <strong><span id="selected-student-count">0</span> student(s) selected</strong>
                    <p class="mt-1 text-xs opacity-80">Students with placement records will be assigned. An existing supervisor assignment will be revoked automatically before reassignment.</p>
                </div>
                <label class="block">
                    <span class="siwes-form-label">Supervisor</span>
                    <select name="supervisor_id" class="siwes-form-control" required>
                        <option value="">Select an active supervisor</option>
                        @foreach ($supervisors as $supervisor)
                            <option value="{{ $supervisor->id }}">{{ $supervisor->user?->name ?? 'Unnamed supervisor' }}{{ $supervisor->user?->email ? ' - '.$supervisor->user->email : '' }}</option>
                        @endforeach
                    </select>
                </label>
                <div class="flex justify-end gap-2">
                    <x-ui.button type="button" variant="secondary" data-modal-close>Cancel</x-ui.button>
                    <x-ui.button type="submit" icon="user-check" data-loading-text="Assigning...">Assign Selected Students</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    @endif

    @if ($can('assessments.view') && $value('assessment_status') === 'graded')
        <x-ui.modal id="appeal-assessment-modal" title="Request Grade Review" class="w-[min(34rem,calc(100vw-2rem))]">
            <form method="POST" action="#" class="grid gap-4" data-assessment-appeal-form>
                @csrf
                <p class="text-sm leading-6 text-[var(--text-soft)]">
                    <span data-appeal-student-name class="font-bold text-[var(--text-strong)]">This student</span>'s grade will be subject to review by the supervisor. The supervisor will be emailed and allowed to edit the grade.
                </p>
                <div class="flex justify-end gap-2">
                    <x-ui.button type="button" variant="ghost" data-modal-close>Cancel</x-ui.button>
                    <x-ui.button type="submit" data-loading-text="Sending...">Confirm Appeal</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    @endif
</x-layouts.app-shell>
