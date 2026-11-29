<x-layouts.public title="Late Registration">
    <main class="mx-auto w-full max-w-4xl px-4 py-12 sm:px-6 lg:py-20">
        <div class="mb-8 max-w-2xl"><p class="text-sm font-bold uppercase tracking-[0.18em] text-brand-600">COOU SIWES Portal</p><h1 class="mt-3 text-3xl font-black text-[var(--text-strong)] sm:text-5xl">Late Registration</h1><p class="mt-3 text-[var(--text-soft)]">Submit your information and payment receipt for review by the SIWES administration team.</p></div>
        @if (session('status'))
            <div data-late-success class="fixed inset-0 z-[90] grid place-items-center bg-black/55 p-4 opacity-0 backdrop-blur-sm transition-opacity duration-300" role="alertdialog" aria-modal="true">
                <div class="w-[min(30rem,100%)] max-w-lg translate-y-3 rounded-2xl border border-brand-400/30 bg-[var(--surface-raised)] px-7 py-8 text-center shadow-[0_25px_80px_rgb(0_81_54_/_0.3)] transition duration-300" data-late-success-panel>
                    <span class="mx-auto grid size-16 place-items-center rounded-full bg-brand-700 text-white shadow-[0_12px_28px_rgb(0_81_54_/_0.28)]"><x-ui.icon name="check" class="size-8" /></span>
                    <h2 class="mt-5 text-xl font-black text-[var(--text-strong)]">Registration successful</h2>
                    <p class="mx-auto mt-3 max-w-sm text-sm leading-6 text-[var(--text-soft)]">Registration succesful you will receive a confirmation email containing your SIWES Portal login once your payment is verified</p>
                    <button type="button" data-late-success-close class="mt-7 min-w-32 rounded-lg bg-brand-700 px-5 py-2.5 text-sm font-bold text-white shadow-glow hover:bg-brand-800">OK</button>
                </div>
            </div>
            <script>
                document.addEventListener('DOMContentLoaded', () => {
                    const alert = document.querySelector('[data-late-success]');
                    if (!alert) return;
                    const close = () => { alert.classList.add('opacity-0'); alert.querySelector('[data-late-success-panel]')?.classList.add('translate-y-3'); setTimeout(() => alert.remove(), 300); };
                    requestAnimationFrame(() => { alert.classList.remove('opacity-0'); alert.querySelector('[data-late-success-panel]')?.classList.remove('translate-y-3'); });
                    alert.querySelector('[data-late-success-close]')?.addEventListener('click', close);
                });
            </script>
        @endif
        @if ($errors->any())<x-ui.alert title="Please review the form" tone="danger">{{ $errors->first() }}</x-ui.alert>@endif
        <form method="POST" action="{{ route('late-registration.store') }}" enctype="multipart/form-data" data-ajax="false" class="grid gap-6 rounded-2xl border border-[var(--line)] bg-[var(--surface-raised)] p-5 shadow-[0_20px_60px_rgb(8_15_12_/_0.08)] sm:p-8">
            @csrf
            <div class="grid gap-5 sm:grid-cols-2"><x-ui.input label="Surname" name="surname" required /><x-ui.input label="First Name" name="first_name" required /><x-ui.input label="Other Name" name="last_name" required /><x-ui.input label="Reg No" name="reg_no" required placeholder="2026/CSC/001" /><x-ui.input label="Email Address" type="email" name="email" required /></div>
            <label class="block"><span class="text-sm font-semibold text-[var(--text-strong)]">Payment Receipt</span><input type="file" name="payment_receipt" accept=".jpg,.jpeg,.png,.webp,.pdf" required data-late-receipt-input class="siwes-form-control mt-2 file:mr-3 file:rounded-lg file:border-0 file:bg-brand-600 file:px-3 file:py-2 file:font-semibold file:text-white"><span class="mt-2 block text-xs text-[var(--text-soft)]">JPG, PNG, WEBP, or PDF up to 5MB.</span><span data-late-receipt-preview class="mt-3 hidden overflow-hidden rounded-xl border border-[var(--line)] bg-[var(--surface-muted)] p-3"></span></label>
            <div class="flex flex-wrap justify-end gap-3 border-t border-[var(--line)] pt-5"><a href="{{ route('home') }}" class="rounded-lg border border-[var(--line)] px-5 py-3 text-sm font-semibold text-[var(--text-strong)]">Back Home</a><button type="submit" class="rounded-lg bg-brand-600 px-5 py-3 text-sm font-semibold text-white shadow-glow hover:bg-brand-700">Submit Registration</button></div>
        </form>
    </main>
</x-layouts.public>
<script>
    document.addEventListener('DOMContentLoaded', () => {
        const input = document.querySelector('[data-late-receipt-input]');
        const preview = document.querySelector('[data-late-receipt-preview]');
        if (!input || !preview) return;
        input.addEventListener('change', () => {
            const file = input.files?.[0];
            preview.replaceChildren();
            preview.classList.toggle('hidden', !file);
            if (!file) return;
            if (file.type.startsWith('image/')) {
                const image = document.createElement('img');
                const reader = new FileReader();
                reader.onload = () => {
                    image.src = String(reader.result || '');
                    image.alt = 'Selected payment receipt preview';
                    image.className = 'max-h-72 w-full rounded-lg object-contain';
                    preview.append(image);
                };
                reader.readAsDataURL(file);
                return;
            }
            preview.innerHTML = `<div class="flex items-center gap-3 text-sm font-semibold text-[var(--text-strong)]"><span class="grid size-10 place-items-center rounded-lg bg-brand-500/15 text-brand-700">PDF</span><span class="min-w-0 truncate">${file.name}</span></div>`;
        });
    });
</script>
