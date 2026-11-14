@php
    $assignment = $student->activeSupervisorAssignment;
    $supervisor = $assignment?->supervisor;
    $supervisorUser = $supervisor?->user;
    $navigation = [
        ['label' => 'Dashboard', 'href' => route('student.dashboard'), 'icon' => 'D'],
        ['label' => 'Profile', 'href' => route('student.profile.show'), 'icon' => 'user-circle'],
        ['label' => 'My Ticket', 'href' => route('student.tickets.index'), 'icon' => 'ticket'],
        ['label' => 'Placement', 'href' => route('student.placements.ticket'), 'icon' => 'briefcase'],
        ['label' => 'Payment', 'href' => route('student.payments.index'), 'icon' => 'K'],
    ];
@endphp

<x-layouts.app-shell title="My Supervisor" role="Student" :navigation="$navigation">
    <div class="mx-auto max-w-3xl space-y-6">
        <header>
            <p class="text-xs font-bold uppercase tracking-[0.16em] text-brand-600 dark:text-brand-300">Student support</p>
            <h1 class="mt-1 text-2xl font-bold text-[var(--text-strong)]">My Supervisor</h1>
            <p class="mt-1 text-sm leading-6 text-[var(--text-soft)]">View the supervisor assigned to your SIWES placement.</p>
        </header>

        @if (! $showSupervisors)
            <x-ui.card class="text-center">
                <span class="mx-auto grid size-16 place-items-center rounded-2xl bg-[var(--surface-muted)] text-[var(--text-soft)]">
                    <x-ui.icon name="user-check" class="size-8" />
                </span>
                <h2 class="mt-4 text-lg font-bold text-[var(--text-strong)]">Supervisor details are currently unavailable</h2>
                <p class="mx-auto mt-2 max-w-md text-sm leading-6 text-[var(--text-soft)]">The SIWES office has not enabled supervisor visibility for students yet.</p>
            </x-ui.card>
        @elseif (! $assignment || ! $supervisorUser)
            <x-ui.card class="text-center">
                <span class="mx-auto grid size-16 place-items-center rounded-2xl bg-brand-100 text-brand-700 dark:bg-brand-400/20 dark:text-brand-200">
                    <x-ui.icon name="user-check" class="size-8" />
                </span>
                <h2 class="mt-4 text-lg font-bold text-[var(--text-strong)]">No supervisor assigned yet</h2>
                <p class="mx-auto mt-2 max-w-md text-sm leading-6 text-[var(--text-soft)]">Your assigned supervisor details will appear here once the SIWES office completes your assignment.</p>
            </x-ui.card>
        @else
            <article class="relative overflow-hidden rounded-[1.75rem] bg-brand-600 p-6 text-white shadow-[0_24px_70px_rgb(0_81_54_/_0.24)] sm:p-8">
                <div class="absolute inset-0 -z-0 bg-[linear-gradient(125deg,transparent_0%,transparent_58%,rgba(255,255,255,0.08)_58%,rgba(255,255,255,0.08)_65%,transparent_65%,transparent_72%,rgba(255,255,255,0.08)_72%,rgba(255,255,255,0.08)_80%,transparent_80%)]"></div>
                <div class="relative z-10 flex flex-col gap-6 sm:flex-row sm:items-center">
                    <div class="grid size-24 shrink-0 place-items-center rounded-3xl bg-white/15 ring-1 ring-white/20">
                        <x-ui.icon name="user-check" class="size-12" />
                    </div>
                    <div class="min-w-0">
                        <p class="text-xs font-bold uppercase tracking-[0.16em] text-white/70">Assigned SIWES Supervisor</p>
                        <h2 class="mt-2 break-words text-2xl font-bold sm:text-3xl">{{ $supervisorUser->name }}</h2>
                        <p class="mt-2 text-sm text-white/75">Your placement supervision contact</p>
                    </div>
                </div>
                <dl class="relative z-10 mt-8 grid gap-3 sm:grid-cols-2">
                    <div class="rounded-2xl bg-white/10 p-4 ring-1 ring-white/10">
                        <dt class="text-xs font-bold uppercase tracking-wide text-white/65">Supervisor Name</dt>
                        <dd class="mt-2 break-words text-base font-bold">{{ $supervisorUser->name }}</dd>
                    </div>
                    <div class="rounded-2xl bg-white/10 p-4 ring-1 ring-white/10">
                        <dt class="text-xs font-bold uppercase tracking-wide text-white/65">Phone Number</dt>
                        <dd class="mt-2 break-words text-base font-bold">{{ $supervisorUser->phone ?: 'Not provided' }}</dd>
                    </div>
                </dl>
            </article>
        @endif
    </div>
</x-layouts.app-shell>
