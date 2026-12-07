@php
    $openAssignments = $assignments->filter(fn ($assignment) => $assignment->assessment === null);
    $navigation = [
        ['label' => 'Dashboard', 'href' => route('supervisor.dashboard'), 'icon' => 'D'],
        ['label' => 'Assigned Students', 'href' => route('supervisor.students.index'), 'icon' => 'S'],
        ['label' => 'Assessment Score Sheet', 'href' => route('supervisor.assessments.index'), 'active' => true, 'icon' => 'A'],
    ];
@endphp

<x-layouts.app-shell title="Assessments" role="Supervisor" :navigation="$navigation">
    <div class="grid gap-4 md:grid-cols-3">
        <x-ui.stat-card label="Open Assessments" :value="$openAssignments->count()" meta="Assigned and not scored" />
        <x-ui.stat-card label="Completed" :value="$assessments->count()" meta="Submitted feedback" tone="cyan" />
        <x-ui.stat-card label="Rubric Items" :value="$rubricItems->count()" meta="Active scoring criteria" tone="amber" />
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-[0.85fr_1.15fr]">
        <x-ui.card title="Submit Assessment" description="Scores are validated against the active rubric.">
            <form method="POST" action="{{ route('supervisor.assessments.store') }}" class="grid gap-4">
                @csrf
                <label class="block">
                    <span class="text-sm font-medium text-[var(--text-strong)]">Student</span>
                    <input type="search" name="assessment_student_search" class="siwes-form-control mt-2" placeholder="Live search by student name or reg no..." data-option-search="#assessment-student-select">
                    <select id="assessment-student-select" name="student_id" class="siwes-form-control mt-2" required>
                        <option value="">Select assigned student</option>
                        @foreach ($openAssignments as $assignment)
                            <option value="{{ $assignment->student->id }}">
                                {{ $assignment->student->user->name }} - {{ $assignment->student->matric_no }} - {{ $assignment->student->department?->name ?? 'N/A' }}
                            </option>
                        @endforeach
                    </select>
                </label>

                <div class="grid gap-3">
                    @forelse ($rubricItems as $item)
                        <div class="rounded-lg border border-[var(--line)] bg-[var(--surface-muted)] p-3">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="text-sm font-semibold">{{ $item->name }}</p>
                                    <p class="mt-1 text-xs text-[var(--text-soft)]">Max {{ $item->max_score }} marks</p>
                                </div>
                                <input name="scores[{{ $item->id }}]" type="number" min="0" max="{{ $item->max_score }}" data-assessment-score data-assessment-group="assessment-form" class="w-24 rounded-lg border border-[var(--line)] bg-[var(--surface-raised)] px-3 py-2 text-sm" required>
                            </div>
                        </div>
                    @empty
                        <p class="text-sm text-[var(--text-soft)]">No active rubric items have been configured.</p>
                    @endforelse
                </div>

                <div class="rounded-xl border border-brand-600/20 bg-brand-600/5 p-4 text-sm font-bold text-[var(--text-strong)]">
                    Total Grade:
                    <span data-assessment-total data-assessment-group="assessment-form">0</span>
                    / {{ $rubricItems->sum('max_score') }}
                </div>

                <label class="block">
                    <span class="text-sm font-medium text-[var(--text-strong)]">Feedback</span>
                    <textarea name="feedback" rows="5" class="siwes-form-control mt-2" required placeholder="Structured supervisor feedback for the student"></textarea>
                </label>
                <x-ui.button type="submit">Submit Assessment</x-ui.button>
            </form>
        </x-ui.card>

        <x-ui.card title="Submitted Feedback" description="Search previous submissions in real time.">
            <x-ui.input class="mb-4" label="Live Search" name="assessment_search" placeholder="Search assessed students..." data-live-search="#supervisor-assessments-table tbody tr" />
            <div class="overflow-x-auto rounded-2xl border border-[var(--line)]">
                <table id="supervisor-assessments-table" class="min-w-full divide-y divide-[var(--line)] text-left text-sm">
                    <thead class="bg-brand-600/12 text-xs font-extrabold uppercase text-black dark:bg-white/5 dark:text-brand-100">
                        <tr>
                            <th class="whitespace-nowrap px-4 py-3.5">Student</th>
                            <th class="whitespace-nowrap px-4 py-3.5">Score</th>
                            <th class="whitespace-nowrap px-4 py-3.5">Submitted</th>
                            <th class="px-4 py-3.5">Feedback</th>
                            <th class="whitespace-nowrap px-4 py-3.5">Review</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[var(--line)] bg-[var(--surface-raised)]">
                        @forelse ($assessments as $assessment)
                            <tr class="theme-transition hover:bg-brand-600/5">
                                <td class="whitespace-nowrap px-4 py-3.5 text-[var(--text-strong)]">
                                    {{ $assessment->student->user->name }}
                                    <span class="block text-xs text-[var(--text-soft)]">{{ $assessment->student->matric_no }}</span>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3.5 text-[var(--text-strong)]">{{ $assessment->total_score }} / {{ $assessment->max_score }}</td>
                                <td class="whitespace-nowrap px-4 py-3.5 text-[var(--text-strong)]">{{ $assessment->submitted_at?->toDateTimeString() ?? 'Pending' }}</td>
                                <td class="min-w-48 px-4 py-3.5 text-[var(--text-strong)]">{{ str($assessment->feedback)->limit(80) }}</td>
                                <td class="whitespace-nowrap px-4 py-3.5">
                                    @if ($assessment->status === \App\Models\Assessment::STATUS_REVIEW_REQUESTED)
                                        <x-ui.button type="button" class="px-3 py-2 text-xs" data-modal-target="#review-assessment-{{ $assessment->id }}">Edit Grade</x-ui.button>
                                    @else
                                        <span class="text-xs text-[var(--text-soft)]">No review requested</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-8 text-center text-sm text-[var(--text-soft)]">No submitted assessments yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-ui.card>
    </div>

    @foreach ($assessments->where('status', \App\Models\Assessment::STATUS_REVIEW_REQUESTED) as $assessment)
        <x-ui.modal id="review-assessment-{{ $assessment->id }}" title="Review Grade - {{ $assessment->student->user->name }}" class="w-[min(44rem,calc(100vw-2rem))]">
            <form method="POST" action="{{ route('supervisor.assessments.store') }}" class="grid gap-4">
                @csrf
                <input type="hidden" name="student_id" value="{{ $assessment->student_id }}">

                <div class="grid gap-3">
                    @foreach ($rubricItems as $item)
                        @php($currentScore = $assessment->scores->firstWhere('assessment_rubric_item_id', $item->id)?->score ?? 0)
                        <div class="rounded-lg border border-[var(--line)] bg-[var(--surface-muted)] p-3">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="text-sm font-semibold">{{ $item->name }}</p>
                                    <p class="mt-1 text-xs text-[var(--text-soft)]">Max {{ $item->max_score }} marks</p>
                                </div>
                                <input
                                    name="scores[{{ $item->id }}]"
                                    type="number"
                                    min="0"
                                    max="{{ $item->max_score }}"
                                    value="{{ $currentScore }}"
                                    data-assessment-score
                                    data-assessment-weight="{{ $item->weight }}"
                                    data-assessment-group="appeal-review-{{ $assessment->id }}"
                                    class="w-24 rounded-lg border border-[var(--line)] bg-[var(--surface-raised)] px-3 py-2 text-sm"
                                    required
                                >
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="rounded-xl border border-brand-600/20 bg-brand-600/5 p-4 text-sm font-bold text-[var(--text-strong)]">
                    Revised Total:
                    <span data-assessment-total data-assessment-group="appeal-review-{{ $assessment->id }}">0</span>
                    / {{ $rubricItems->sum(fn ($item) => $item->max_score * $item->weight) }}
                </div>

                <label class="block">
                    <span class="text-sm font-medium text-[var(--text-strong)]">Feedback</span>
                    <textarea name="feedback" rows="5" class="siwes-form-control mt-2" required>{{ $assessment->feedback }}</textarea>
                </label>

                <div class="flex justify-end gap-2">
                    <x-ui.button type="button" variant="ghost" data-modal-close>Cancel</x-ui.button>
                    <x-ui.button type="submit" data-loading-text="Saving...">Save Reviewed Grade</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    @endforeach

    <script>
        const updateAssessmentTotal = (group) => {
            const total = document.querySelector(`[data-assessment-total][data-assessment-group="${group}"]`);
            if (! total) return;

            total.textContent = Array.from(document.querySelectorAll(`[data-assessment-score][data-assessment-group="${group}"]`))
                .reduce((carry, field) => carry + (Number.parseInt(field.value || '0', 10) || 0) * (Number.parseInt(field.dataset.assessmentWeight || '1', 10) || 1), 0);
        };

        document.addEventListener('input', (event) => {
            const input = event.target.closest('[data-assessment-score]');
            if (! input) return;

            updateAssessmentTotal(input.dataset.assessmentGroup);
        });

        document.querySelectorAll('[data-assessment-total]').forEach((total) => {
            updateAssessmentTotal(total.dataset.assessmentGroup);
        });
    </script>
</x-layouts.app-shell>
