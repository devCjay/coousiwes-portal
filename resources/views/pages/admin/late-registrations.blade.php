@php
    $navigation = [
        ['label' => 'Dashboard', 'href' => route('admin.dashboard'), 'icon' => 'D'],
        ['label' => 'Generate List', 'href' => route('admin.generate-list.index'), 'icon' => 'file-text'],
        ['label' => 'Academics', 'href' => route('admin.academics.index'), 'icon' => 'A'],
        ['label' => 'Settings', 'href' => route('admin.settings.index'), 'icon' => 'G'],
    ];
@endphp
<x-layouts.app-shell title="Manage Late Registration" role="Admin" :navigation="$navigation">
    <div class="mx-auto grid max-w-7xl gap-6 p-4 sm:p-6 lg:p-8">
        <div class="flex flex-wrap items-end justify-between gap-4"><div><p class="text-sm font-bold uppercase tracking-[0.16em] text-brand-600">Student intake</p><h1 class="mt-2 text-2xl font-black text-[var(--text-strong)]">Manage Late Registration</h1><p class="mt-1 text-sm text-[var(--text-soft)]">Review payment receipts before creating student portal accounts.</p></div><div class="rounded-xl border border-amber-400/30 bg-amber-400/10 px-5 py-3"><p class="text-xs font-bold uppercase text-[var(--text-soft)]">Pending approvals</p><p class="mt-1 text-2xl font-black text-amber-600">{{ $pendingCount }}</p></div></div>
        <x-ui.card title="Late Registration Submissions" description="Search and review submitted payment receipts.">
            <form method="GET" action="{{ route('admin.late-registrations.index') }}" class="mb-5 grid gap-3 md:grid-cols-[1fr_12rem_auto]" data-ajax="false"><input name="search" value="{{ request('search') }}" class="siwes-form-control" placeholder="Search name, reg no, or email"><select name="status" class="siwes-form-control"><option value="">All statuses</option><option value="pending" @selected(request('status') === 'pending')>Pending</option><option value="approved" @selected(request('status') === 'approved')>Approved</option></select><x-ui.button type="submit" icon="search">Filter</x-ui.button></form>
            <div class="overflow-x-auto rounded-xl border border-[var(--line)]"><table class="min-w-full text-left text-sm"><thead class="bg-[var(--surface-muted)] text-xs uppercase text-[var(--text-soft)]"><tr><th class="px-4 py-3">Applicant</th><th class="px-4 py-3">Reg No</th><th class="px-4 py-3">Email</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Submitted</th><th class="px-4 py-3 text-right">Actions</th></tr></thead><tbody class="divide-y divide-[var(--line)]">@forelse ($registrations as $registration)<tr><td class="px-4 py-3 font-semibold text-[var(--text-strong)]">{{ $registration->applicantName() }}</td><td class="px-4 py-3">{{ $registration->reg_no }}</td><td class="px-4 py-3">{{ $registration->email }}</td><td class="px-4 py-3"><span class="rounded-full px-2.5 py-1 text-xs font-bold {{ $registration->status === 'pending' ? 'bg-amber-400/20 text-amber-700' : 'bg-brand-400/20 text-brand-700' }}">{{ ucfirst($registration->status) }}</span></td><td class="px-4 py-3">{{ $registration->created_at?->format('d M Y, H:i') }}</td><td class="px-4 py-3"><div class="flex justify-end gap-2"><button type="button" class="rounded-lg border border-[var(--line)] px-3 py-2 text-xs font-bold text-[var(--text-strong)]" data-modal-target="#late-registration-{{ $registration->id }}">View</button>@if ($registration->status === 'pending')<form method="POST" action="{{ route('admin.late-registrations.approve', $registration) }}">@csrf<x-ui.button type="submit" size="sm" icon="check">Approve</x-ui.button></form><form method="POST" action="{{ route('admin.late-registrations.reject', $registration) }}" data-confirm="Reject and delete this submission?">@csrf @method('DELETE')<x-ui.button type="submit" size="sm" variant="danger" icon="trash-2">Reject</x-ui.button></form>@endif</div></td></tr>@empty<tr><td colspan="6" class="px-4 py-10 text-center text-sm text-[var(--text-soft)]">No late registration submissions found.</td></tr>@endforelse</tbody></table></div>
            <div class="mt-5">{{ $registrations->links() }}</div>
        </x-ui.card>
    </div>
    @foreach ($registrations as $registration)
        @php
            $receiptDisk = \Illuminate\Support\Facades\Storage::disk('public');
            $receiptIsImage = preg_match('/\.(jpe?g|png|webp)$/i', $registration->payment_receipt_path) === 1;
            $receiptMime = $receiptDisk->mimeType($registration->payment_receipt_path) ?: 'application/octet-stream';
            $receiptData = $receiptIsImage && $receiptDisk->exists($registration->payment_receipt_path)
                ? 'data:'.$receiptMime.';base64,'.base64_encode($receiptDisk->get($registration->payment_receipt_path))
                : null;
        @endphp
        <x-ui.modal id="late-registration-{{ $registration->id }}" title="Late Registration Details" class="w-[min(48rem,calc(100vw-2rem))]"><div class="grid gap-3 text-sm"><div class="grid gap-3 sm:grid-cols-2">@foreach ([['Surname', $registration->surname], ['First Name', $registration->first_name], ['Other Name', $registration->last_name ?: 'N/A'], ['Reg No', $registration->reg_no], ['Email', $registration->email], ['Status', ucfirst($registration->status)]] as [$label, $value])<div class="rounded-xl border border-[var(--line)] bg-[var(--surface-muted)] p-3"><p class="text-xs font-bold uppercase text-[var(--text-soft)]">{{ $label }}</p><p class="mt-1 font-semibold text-[var(--text-strong)]">{{ $value }}</p></div>@endforeach</div><div class="overflow-hidden rounded-xl border border-[var(--line)] bg-[var(--surface-muted)]"><p class="border-b border-[var(--line)] px-4 py-3 text-xs font-bold uppercase text-[var(--text-soft)]">Payment Receipt</p>@if ($receiptData)<img src="{{ $receiptData }}" alt="Payment receipt for {{ $registration->reg_no }}" class="max-h-[28rem] w-full object-contain p-3">@elseif ($receiptIsImage)<p class="p-6 text-center text-sm text-rose-600">The stored receipt file could not be found.</p>@else<iframe src="{{ route('admin.late-registrations.receipt', $registration) }}" title="Payment receipt for {{ $registration->reg_no }}" class="h-[28rem] w-full"></iframe>@endif</div><div class="flex justify-end gap-2">@if ($registration->status === 'pending')<form method="POST" action="{{ route('admin.late-registrations.approve', $registration) }}">@csrf<x-ui.button type="submit" icon="check">Approve</x-ui.button></form><form method="POST" action="{{ route('admin.late-registrations.reject', $registration) }}" data-confirm="Reject and delete this submission?"><input type="hidden" name="_method" value="DELETE">@csrf<x-ui.button type="submit" variant="danger" icon="trash-2">Reject / Delete</x-ui.button></form>@endif</div></div></x-ui.modal>
    @endforeach
    <dialog id="late-rejection-confirm" class="m-auto w-[min(28rem,calc(100vw-2rem))] rounded-2xl border border-[var(--line)] bg-[var(--surface-raised)] p-0 text-[var(--text-strong)] shadow-[0_30px_90px_rgb(8_15_12_/_0.28)] backdrop:bg-black/55 backdrop:backdrop-blur-sm">
        <div class="border-t-4 border-rose-600 p-6">
            <div class="flex items-start gap-4"><span class="grid size-12 shrink-0 place-items-center rounded-full bg-rose-100 text-rose-700 dark:bg-rose-950 dark:text-rose-300"><x-ui.icon name="trash-2" class="size-6" /></span><div><h2 class="text-lg font-black">Reject submission?</h2><p class="mt-2 text-sm leading-6 text-[var(--text-soft)]">This will permanently delete the late registration submission and its payment receipt. The applicant will receive a rejection email.</p></div></div>
            <div class="mt-6 flex justify-end gap-2"><button type="button" data-late-rejection-cancel class="rounded-lg border border-[var(--line)] px-4 py-2.5 text-sm font-bold text-[var(--text-strong)]">Cancel</button><button type="button" data-late-rejection-confirm class="rounded-lg bg-rose-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-rose-700">Reject / Delete</button></div>
        </div>
    </dialog>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const dialog = document.querySelector('#late-rejection-confirm');
            if (!dialog) return;
            let pendingForm = null;
            document.querySelectorAll('form[data-confirm]').forEach((form) => {
                form.dataset.ajax = 'false';
                form.addEventListener('submit', (event) => {
                    if (form.dataset.confirmed === '1') {
                        form.dataset.confirmed = '0';
                        return;
                    }
                    event.preventDefault();
                    pendingForm = form;
                    dialog.showModal();
                });
            });
            dialog.querySelector('[data-late-rejection-cancel]')?.addEventListener('click', () => { pendingForm = null; dialog.close(); });
            dialog.querySelector('[data-late-rejection-confirm]')?.addEventListener('click', () => {
                if (!pendingForm) return;
                pendingForm.dataset.confirmed = '1';
                dialog.close();
                pendingForm.requestSubmit();
            });
        });
    </script>
</x-layouts.app-shell>
