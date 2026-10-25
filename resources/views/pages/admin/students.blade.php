@php
    $navigation = [
        ['label' => 'Dashboard', 'href' => route('admin.dashboard'), 'icon' => 'D'],
        ['label' => 'Generate List', 'href' => route('admin.generate-list.index'), 'icon' => 'file-text'],
        ['label' => 'Students', 'href' => route('admin.students.index'), 'active' => true, 'icon' => 'S'],
        ['label' => 'Reports', 'href' => route('admin.reports.index'), 'icon' => 'R'],
        ['label' => 'Rubric', 'href' => route('admin.assessments.rubric.index'), 'icon' => 'A'],
        ['label' => 'Academics', 'href' => route('admin.academics.index'), 'icon' => 'A'],
        ['label' => 'Settings', 'href' => route('admin.settings.index'), 'icon' => 'G'],
    ];

    $studentStatus = fn ($student): string => $student->activation_status;
    $academicYear = function ($session): string {
        if (! $session?->name) {
            return 'N/A';
        }

        return preg_replace('/^(\d{4})\/(\d{2})?(\d{2})$/', '$1/$3', $session->name) ?: $session->name;
    };
    $studentYear = function ($student): string {
        $level = $student->placement?->academicLevel?->level ?? $student->academicLevel?->level;

        return $level ? (string) max(1, (int) floor($level / 100)) : 'N/A';
    };
    $can = fn (string $permission): bool => \App\Support\PortalPermission::userHas(auth('admin')->user(), $permission);
@endphp

<x-layouts.app-shell title="Student Management" role="Admin" :navigation="$navigation">
    @if (session('status'))
        <x-ui.alert title="Saved" tone="success">{{ session('status') }}</x-ui.alert>
    @endif

    @if ($errors->any())
        <x-ui.alert title="Action required" tone="danger">{{ $errors->first() }}</x-ui.alert>
    @endif

    <div class="grid gap-4 md:grid-cols-4">
        <x-ui.stat-card label="Students" :value="$students->total()" meta="Current filtered list" />
        <x-ui.stat-card label="Active" :value="$students->getCollection()->filter(fn ($student) => $studentStatus($student) === 'active')->count()" meta="Activated accounts" tone="cyan" />
        <x-ui.stat-card label="Inactive" :value="$students->getCollection()->filter(fn ($student) => $studentStatus($student) === 'inactive')->count()" meta="Inactive accounts" tone="amber" />
        <x-ui.stat-card label="Imports" :value="$imports->count()" meta="Recent upload history" tone="rose" />
    </div>

    <x-ui.card class="mt-6" title="Student List" description="Search, filter, export, suspend, and reactivate student records.">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-[var(--line)] bg-[var(--surface-muted)] p-3">
            <div>
                <p class="text-sm font-semibold text-[var(--text-strong)]">Student actions</p>
                <p class="mt-1 text-xs text-[var(--text-soft)]">Create a single record or preview a bulk import without leaving the list.</p>
            </div>
            @if ($can('students.create') || $can('students.import') || $can('students.export') || $can('students.update'))
                <div class="flex flex-wrap gap-2">
                    @if ($can('students.update'))
                        <x-ui.button type="submit" form="bulk-delete-students-form" variant="danger" onclick="return confirm('Permanently delete the selected students and all related records?');">
                            <x-ui.icon name="trash" class="size-4" />
                            Delete Selected Students
                        </x-ui.button>
                        <x-ui.button type="submit" form="delete-without-placement-form" variant="danger" :disabled="$studentsWithoutPlacementCount === 0" onclick="return confirm('Permanently delete {{ $studentsWithoutPlacementCount }} student(s) without a placement record and all related records? This cannot be undone.');">
                            <x-ui.icon name="trash" class="size-4" />
                            Delete Students Without Placement ({{ number_format($studentsWithoutPlacementCount) }})
                        </x-ui.button>
                    @endif
                    @if ($can('students.create'))
                        <x-ui.button type="button" data-modal-target="#add-student-modal">
                            <x-ui.icon name="user-plus" class="size-4" />
                            Add Student
                        </x-ui.button>
                    @endif
                    @if ($can('students.import'))
                        <x-ui.button type="button" variant="secondary" data-modal-target="#bulk-upload-modal">
                            <x-ui.icon name="upload" class="size-4" />
                            Bulk Upload
                        </x-ui.button>
                    @endif
                    @if ($can('students.export'))
                        <x-ui.button type="button" variant="secondary" data-modal-target="#download-posting-modal">
                            <x-ui.icon name="download" class="size-4" />
                            Download Student Posting
                        </x-ui.button>
                    @endif
                </div>
            @endif
        </div>
        @if ($can('students.update'))
            <p class="-mt-2 mb-4 text-xs font-semibold text-rose-700 dark:text-rose-200">
                Affected rows: {{ number_format($studentsWithoutPlacementCount) }} student(s) without placement records.
            </p>
        @endif

        <form method="GET" action="{{ route('admin.students.index') }}" data-ajax="false" class="mb-4 grid gap-3 lg:grid-cols-[1fr_12rem_12rem_auto]">
            <x-ui.input label="Search" name="search" value="{{ request('search') }}" placeholder="Name, email, or reg no..." data-live-search="#students-management-table tbody tr" />
            <label class="block">
                <span class="text-sm font-medium text-[var(--text-strong)]">Status</span>
                <select name="status" class="siwes-form-control mt-2">
                    <option value="">All</option>
                    @foreach (['inactive', 'active', 'suspended'] as $status)
                        <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>
                    @endforeach
                </select>
            </label>
            <label class="block">
                <span class="text-sm font-medium text-[var(--text-strong)]">Session</span>
                <select name="academic_session_id" class="siwes-form-control mt-2">
                    <option value="">All</option>
                    @foreach ($sessions as $session)
                        <option value="{{ $session->id }}" @selected((string) request('academic_session_id') === (string) $session->id)>{{ $session->name }}</option>
                    @endforeach
                </select>
            </label>
            <div class="flex items-end gap-2">
                <x-ui.button type="submit">Filter</x-ui.button>
                @if ($can('students.export'))
                    <x-ui.button :href="route('admin.students.export')" variant="secondary">Export</x-ui.button>
                @endif
            </div>
        </form>

        @if ($can('students.update'))
            <form id="bulk-delete-students-form" method="POST" action="{{ route('admin.students.destroy-many') }}">
                @csrf
                @method('DELETE')
            </form>
            <form id="delete-without-placement-form" method="POST" action="{{ route('admin.students.destroy-without-placement') }}">
                @csrf
                @method('DELETE')
            </form>
        @endif

        <div class="overflow-hidden rounded-2xl border border-[var(--line)] bg-[var(--surface-raised)]">
            <div class="overflow-x-auto">
                <table id="students-management-table" class="min-w-[68rem] w-full divide-y divide-[var(--line)] text-left text-sm">
                    <thead class="bg-[var(--surface-muted)] text-xs font-extrabold text-[var(--text-strong)]">
                        <tr>
                            @if ($can('students.update'))
                                <th class="w-12 whitespace-nowrap px-4 py-3">
                                    <input type="checkbox" class="rounded border-[var(--line)]" data-check-all="[data-student-checkbox]" aria-label="Select all students">
                                </th>
                            @endif
                            <th class="whitespace-nowrap px-4 py-3">Name</th>
                            <th class="whitespace-nowrap px-4 py-3">Reg No</th>
                            <th class="whitespace-nowrap px-4 py-3">Faculty</th>
                            <th class="whitespace-nowrap px-4 py-3">Course</th>
                            <th class="whitespace-nowrap px-4 py-3">Year</th>
                            <th class="whitespace-nowrap px-4 py-3">Academic Year</th>
                            <th class="whitespace-nowrap px-4 py-3">Phone</th>
                            <th class="whitespace-nowrap px-4 py-3">Email</th>
                            <th class="whitespace-nowrap px-4 py-3">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[var(--line)]">
                        @forelse ($students as $student)
                            @php
                                $status = $studentStatus($student);
                                $statusClasses = match ($status) {
                                    'active' => 'border border-emerald-700/20 bg-emerald-600 text-white dark:border-emerald-200/20 dark:bg-emerald-500 dark:text-white',
                                    'suspended' => 'border border-rose-700/20 bg-rose-100 text-rose-800 dark:border-rose-200/20 dark:bg-rose-400/18 dark:text-rose-100',
                                    default => 'border border-red-700/20 bg-red-600 text-white dark:border-red-200/20 dark:bg-red-500 dark:text-white',
                                };
                                $profilePhotoUrl = $student->user->profilePhotoUrl();
                                $initials = collect(explode(' ', trim($student->user->name)))
                                    ->filter()
                                    ->take(2)
                                    ->map(fn ($part) => strtoupper(substr($part, 0, 1)))
                                    ->join('') ?: 'ST';
                            @endphp
                            <tr class="theme-transition hover:bg-brand-600/5">
                                @if ($can('students.update'))
                                    <td class="whitespace-nowrap px-4 py-3">
                                        <input
                                            type="checkbox"
                                            name="student_ids[]"
                                            value="{{ $student->id }}"
                                            form="bulk-delete-students-form"
                                            class="rounded border-[var(--line)]"
                                            data-student-checkbox
                                            aria-label="Select {{ $student->user->name }}"
                                        >
                                    </td>
                                @endif
                                <td class="whitespace-nowrap px-4 py-3">
                                    <div class="flex min-w-0 items-center gap-3">
                                        <span class="grid size-10 shrink-0 place-items-center overflow-hidden rounded-xl border border-brand-600/15 bg-brand-600 text-xs font-black text-white shadow-[0_10px_24px_rgb(0_81_54_/_0.10)]">
                                            @if ($profilePhotoUrl)
                                                <img src="{{ $profilePhotoUrl }}" alt="{{ $student->user->name }} profile photo" class="h-full w-full object-cover">
                                            @else
                                                {{ $initials }}
                                            @endif
                                        </span>
                                        <a class="min-w-0 truncate font-extrabold text-brand-700 underline-offset-2 hover:text-brand-600 hover:underline dark:text-brand-200 dark:hover:text-brand-100" href="{{ route('admin.students.show', $student) }}">
                                            {{ $student->user->name }}
                                        </a>
                                    </div>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-[var(--text-strong)]">{{ $student->matric_no }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-[var(--text-strong)]">{{ $student->faculty?->name ?? 'N/A' }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-[var(--text-strong)]">{{ $student->department?->name ?? 'N/A' }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-[var(--text-strong)]">{{ $studentYear($student) }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-[var(--text-strong)]">{{ $academicYear($student->placement?->academicSession ?? $student->academicSession) }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-[var(--text-strong)]">{{ $student->user->phone ?: 'N/A' }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-[var(--text-strong)]">{{ $student->user->email ?: 'N/A' }}</td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    <span class="inline-flex rounded-md px-2.5 py-1 text-xs font-extrabold uppercase {{ $statusClasses }}">{{ $status }}</span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ $can('students.update') ? 10 : 9 }}" class="px-4 py-8 text-center text-sm text-[var(--text-soft)]">No students found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="mt-4">
            {{ $students->links() }}
        </div>
    </x-ui.card>

    <x-ui.card id="bulk-upload" class="mt-6" title="Import History" description="Recent upload attempts, immediate imports, and queued processing results.">
        <x-ui.data-table
            id="student-imports-table"
            :headers="['File', 'Status', 'Rows', 'Success', 'Failed']"
            :rows="$imports->map(fn ($import) => [
                e($import->original_filename),
                e(ucfirst($import->status)),
                (string) $import->total_rows,
                (string) $import->successful_rows,
                (string) $import->failed_rows,
            ])->all()"
        />
    </x-ui.card>

    @if ($can('students.create'))
        <x-ui.modal id="add-student-modal" title="Add Student" class="w-[min(64rem,calc(100vw-2rem))]">
            <form method="POST" action="{{ route('admin.students.store') }}" class="grid gap-4">
                @csrf
                <div class="grid gap-3 md:grid-cols-4">
                    <x-ui.input label="SURNAME" name="last_name" placeholder="Surname" />
                    <x-ui.input label="FIRST NAME" name="first_name" placeholder="First name" required />
                    <x-ui.input label="OTHER NAME" name="middle_name" placeholder="Other name" />
                    <x-ui.input label="REG NO" name="matric_no" placeholder="2026/CSC/001" required />
                </div>
                <fieldset class="rounded-2xl border border-[var(--line)] bg-[var(--surface-muted)] p-4">
                    <legend class="px-1 text-sm font-semibold text-[var(--text-strong)]">Activation Status</legend>
                    <p class="mt-1 text-xs text-[var(--text-soft)]">Active students receive a newly generated ticket assigned to them. Existing reserved tickets are never reused.</p>
                    <input type="hidden" name="activation_status" value="inactive">
                    <label class="mt-4 flex w-full cursor-pointer items-center justify-between gap-4 rounded-2xl border border-[var(--line)] bg-[var(--surface)] px-4 py-3 text-sm font-extrabold text-[var(--text-strong)] transition hover:border-brand-400 sm:w-fit sm:min-w-80">
                        <span>Inactive</span>
                        <span class="relative inline-flex h-8 w-16 shrink-0 items-center">
                            <input type="checkbox" name="activation_status" value="active" class="peer sr-only" aria-label="Toggle student activation status">
                            <span class="absolute inset-0 rounded-full bg-red-100 transition peer-checked:bg-brand-600 dark:bg-red-400/20 dark:peer-checked:bg-brand-500"></span>
                            <span class="absolute left-1 top-1 grid size-6 place-items-center rounded-full bg-white text-red-600 shadow-sm transition peer-checked:translate-x-8 peer-checked:text-brand-700">
                                <span class="size-2 rounded-full bg-current"></span>
                            </span>
                        </span>
                        <span>Active</span>
                    </label>
                </fieldset>
                <fieldset class="rounded-2xl border border-[var(--line)] bg-[var(--surface-muted)] p-4">
                    <legend class="px-1 text-sm font-semibold text-[var(--text-strong)]">Workshop Fee Status</legend>
                    <p class="mt-1 text-xs text-[var(--text-soft)]">Mark this student as having paid the workshop fee manually. If active, no workshop-fee checkout is required.</p>
                    <input type="hidden" name="workshop_fee_paid" value="0">
                    <label class="mt-4 flex w-full cursor-pointer items-center justify-between gap-4 rounded-2xl border border-[var(--line)] bg-[var(--surface)] px-4 py-3 text-sm font-extrabold text-[var(--text-strong)] transition hover:border-brand-400 sm:w-fit sm:min-w-80">
                        <span>Inactive</span>
                        <span class="relative inline-flex h-8 w-16 shrink-0 items-center">
                            <input type="checkbox" name="workshop_fee_paid" value="1" class="peer sr-only" aria-label="Toggle workshop fee paid status">
                            <span class="absolute inset-0 rounded-full bg-red-100 transition peer-checked:bg-brand-600 dark:bg-red-400/20 dark:peer-checked:bg-brand-500"></span>
                            <span class="absolute left-1 top-1 grid size-6 place-items-center rounded-full bg-white text-red-600 shadow-sm transition peer-checked:translate-x-8 peer-checked:text-brand-700">
                                <span class="size-2 rounded-full bg-current"></span>
                            </span>
                        </span>
                        <span>Active</span>
                    </label>
                </fieldset>
                <div class="flex justify-end gap-2 border-t border-[var(--line)] pt-4">
                    <x-ui.button type="button" variant="ghost" data-modal-close>Cancel</x-ui.button>
                    <x-ui.button type="submit">Create Student</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    @endif

    @if ($can('students.import'))
        <x-ui.modal id="bulk-upload-modal" title="Bulk Upload" class="w-[min(52rem,calc(100vw-2rem))]">
            <div class="max-h-[75vh] overflow-y-auto pr-1">
                <p class="mb-4 text-sm text-[var(--text-soft)]">Upload CSV or XLSX files for preview, duplicate detection, immediate import, or queued processing for larger files.</p>
                <div class="mb-4 flex flex-wrap gap-2">
                    <x-ui.button :href="route('admin.students.template', 'csv')" variant="secondary">CSV Template</x-ui.button>
                    <x-ui.button :href="route('admin.students.template', 'xlsx')" variant="secondary">XLSX Template</x-ui.button>
                </div>
                <form method="POST" action="{{ route('admin.students.imports.preview') }}" enctype="multipart/form-data" class="grid gap-4" data-preview-target="#student-import-preview" data-ajax-reset="false">
                    @csrf
                    <fieldset class="rounded-2xl border border-[var(--line)] bg-[var(--surface-muted)] p-4">
                        <legend class="px-1 text-sm font-semibold text-[var(--text-strong)]">Auto Activate Uploaded Students</legend>
                        <p class="mt-1 text-xs text-[var(--text-soft)]">Active imported students receive a newly generated ticket assigned to them. Existing reserved tickets are never reused.</p>
                        <input type="hidden" name="auto_activate" value="0">
                        <label class="mt-4 flex w-full cursor-pointer items-center justify-between gap-4 rounded-2xl border border-[var(--line)] bg-[var(--surface)] px-4 py-3 text-sm font-extrabold text-[var(--text-strong)] transition hover:border-brand-400 sm:w-fit sm:min-w-80">
                            <span>Inactive</span>
                            <span class="relative inline-flex h-8 w-16 shrink-0 items-center">
                                <input type="checkbox" name="auto_activate" value="1" class="peer sr-only" aria-label="Toggle automatic activation for uploaded students">
                                <span class="absolute inset-0 rounded-full bg-red-100 transition peer-checked:bg-brand-600 dark:bg-red-400/20 dark:peer-checked:bg-brand-500"></span>
                                <span class="absolute left-1 top-1 grid size-6 place-items-center rounded-full bg-white text-red-600 shadow-sm transition peer-checked:translate-x-8 peer-checked:text-brand-700">
                                    <span class="size-2 rounded-full bg-current"></span>
                                </span>
                            </span>
                            <span>Active</span>
                        </label>
                    </fieldset>
                    <fieldset class="rounded-2xl border border-[var(--line)] bg-[var(--surface-muted)] p-4">
                        <legend class="px-1 text-sm font-semibold text-[var(--text-strong)]">Workshop Fee Status</legend>
                        <p class="mt-1 text-xs text-[var(--text-soft)]">Mark uploaded students as having paid the workshop fee manually. If active, no workshop-fee checkout is required.</p>
                        <input type="hidden" name="workshop_fee_paid" value="0">
                        <label class="mt-4 flex w-full cursor-pointer items-center justify-between gap-4 rounded-2xl border border-[var(--line)] bg-[var(--surface)] px-4 py-3 text-sm font-extrabold text-[var(--text-strong)] transition hover:border-brand-400 sm:w-fit sm:min-w-80">
                            <span>Inactive</span>
                            <span class="relative inline-flex h-8 w-16 shrink-0 items-center">
                                <input type="checkbox" name="workshop_fee_paid" value="1" class="peer sr-only" aria-label="Toggle workshop fee paid status for uploaded students">
                                <span class="absolute inset-0 rounded-full bg-red-100 transition peer-checked:bg-brand-600 dark:bg-red-400/20 dark:peer-checked:bg-brand-500"></span>
                                <span class="absolute left-1 top-1 grid size-6 place-items-center rounded-full bg-white text-red-600 shadow-sm transition peer-checked:translate-x-8 peer-checked:text-brand-700">
                                    <span class="size-2 rounded-full bg-current"></span>
                                </span>
                            </span>
                            <span>Active</span>
                        </label>
                    </fieldset>
                    <x-ui.input label="Student File" name="students_file" type="file" accept=".csv,.txt,.xlsx" required />
                    <x-ui.button type="submit">Preview Import</x-ui.button>
                </form>
                <div id="student-import-preview" class="mt-4"></div>
            </div>
        </x-ui.modal>
    @endif

    @if ($can('students.export'))
        <x-ui.modal id="download-posting-modal" title="Download Student Posting List" class="w-[min(30rem,calc(100vw-2rem))]">
            <form method="GET" action="{{ route('admin.students.posting-list') }}" data-ajax="false" class="grid gap-4">
                <label class="block">
                    <span class="text-sm font-medium text-[var(--text-strong)]">Filter by Student Level (Optional)</span>
                    <select name="academic_level_id" class="siwes-form-control mt-2">
                        <option value="">All Levels</option>
                        @foreach ($postingLevels as $level)
                            <option value="{{ $level->id }}">{{ $level->name }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="block">
                    <span class="text-sm font-medium text-[var(--text-strong)]">Filter by State (Optional)</span>
                    <select name="state" class="siwes-form-control mt-2">
                        <option value="">All States</option>
                        @foreach ($postingStates as $state)
                            <option value="{{ $state }}">{{ $state }}</option>
                        @endforeach
                    </select>
                </label>

                <div class="flex justify-end gap-2 border-t border-[var(--line)] pt-4">
                    <x-ui.button type="button" variant="ghost" data-modal-close>Cancel</x-ui.button>
                    <x-ui.button type="submit">Download</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    @endif
</x-layouts.app-shell>
