@php
    $isStaff = ($staff ?? null) !== null;
    $recipientName = $gymMember->name ?? ($staff->name ?? '');
    $generalErrors = collect($errors->getMessages())
        ->except('consented')
        ->flatten();
@endphp

<x-consent.biometric-layout
    title="Biometric Consent"
    :gym="$gym"
    :consent-version="$consentVersion"
>
    <article class="overflow-hidden rounded-2xl border border-black/[0.09] bg-white shadow-[0_24px_48px_-24px_rgba(15,23,42,0.16)] dark:border-white/[0.09] dark:bg-[#141414] dark:shadow-[0_24px_48px_-20px_rgba(0,0,0,0.85)]">
        {{-- Document Header --}}
        <header class="border-b border-black/[0.08] px-5 py-6 sm:px-8 sm:py-7 dark:border-white/[0.08]">
            <div class="flex items-start justify-between gap-5">
                <div class="min-w-0 space-y-2.5">
                    <h1 class="consent-font-display text-2xl font-bold tracking-[-0.025em] text-[#141412] sm:text-[1.875rem] sm:leading-tight dark:text-white">
                        Biometric Data Consent
                    </h1>

                    <p class="max-w-xl text-sm leading-relaxed text-[#4b4a46] sm:text-[0.9375rem] dark:text-[#c9c7c3]">
                        Hello <span class="font-semibold text-[#141412] dark:text-white">{{ $recipientName }}</span>,
                        please review how <span class="font-medium text-[#141412] dark:text-white">{{ $gym->name }}</span> collects, encrypts, and protects your biometric credentials before confirming.
                    </p>

                    <div class="flex flex-wrap items-center gap-2 pt-1">
                        <span class="inline-flex items-center gap-1.5 rounded-full border border-[#84a600]/35 bg-[#cafd00]/25 px-2.5 py-0.5 text-xs font-semibold text-[#364700] dark:border-[#cafd00]/25 dark:bg-[#cafd00]/[0.08] dark:text-[#cafd00]">
                            <x-phosphor-user-check class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                            <span>{{ $isStaff ? 'Staff Authorization' : 'Member Authorization' }}</span>
                        </span>

                        @if (! empty($consentVersion))
                            <span class="consent-tabular text-xs font-medium text-[#595854] dark:text-[#9e9c99]">
                                Policy v{{ $consentVersion }}
                            </span>
                        @endif
                    </div>
                </div>

                <div
                    class="hidden h-12 w-12 shrink-0 items-center justify-center rounded-xl border border-[#84a600]/35 bg-[#cafd00]/25 text-[#364700] sm:flex dark:border-[#cafd00]/25 dark:bg-[#cafd00]/[0.08] dark:text-[#cafd00]"
                    aria-hidden="true"
                >
                    <x-phosphor-fingerprint class="h-6 w-6" />
                </div>
            </div>
        </header>

        {{-- Policy Disclosure Ledger --}}
        <section
            aria-label="Biometric data policy overview"
            class="grid grid-cols-1 sm:grid-cols-2"
        >
            {{-- Why we collect --}}
            <div class="border-b border-black/[0.08] p-5 sm:border-r sm:p-6 dark:border-white/[0.08]">
                <div class="mb-3 flex items-center gap-2.5">
                    <x-phosphor-door-open class="h-[18px] w-[18px] shrink-0 text-[#4a5e00] dark:text-[#cafd00]" aria-hidden="true" />
                    <h2 class="consent-font-display text-sm font-semibold tracking-[-0.01em] text-[#141412] sm:text-[0.9375rem] dark:text-white">
                        Why we collect biometric data
                    </h2>
                </div>
                <ul class="space-y-2 text-sm leading-relaxed text-[#4b4a46] dark:text-[#c9c7c3]">
                    <li class="flex items-start gap-2.5">
                        <span class="mt-2 h-1 w-1 shrink-0 rounded-full bg-[#5a7300] dark:bg-[#cafd00]" aria-hidden="true"></span>
                        <span>Gym check-in — fast and contactless</span>
                    </li>
                    <li class="flex items-start gap-2.5">
                        <span class="mt-2 h-1 w-1 shrink-0 rounded-full bg-[#5a7300] dark:bg-[#cafd00]" aria-hidden="true"></span>
                        <span>Door access control — secure entry</span>
                    </li>
                </ul>
            </div>

            {{-- What we collect --}}
            <div class="border-b border-black/[0.08] p-5 sm:p-6 dark:border-white/[0.08]">
                <div class="mb-3 flex items-center gap-2.5">
                    <x-phosphor-scan class="h-[18px] w-[18px] shrink-0 text-[#4a5e00] dark:text-[#cafd00]" aria-hidden="true" />
                    <h2 class="consent-font-display text-sm font-semibold tracking-[-0.01em] text-[#141412] sm:text-[0.9375rem] dark:text-white">
                        What we collect
                    </h2>
                </div>
                <ul class="space-y-2 text-sm leading-relaxed text-[#4b4a46] dark:text-[#c9c7c3]">
                    <li class="flex items-start gap-2.5">
                        <span class="mt-2 h-1 w-1 shrink-0 rounded-full bg-[#5a7300] dark:bg-[#cafd00]" aria-hidden="true"></span>
                        <span>Face scan and/or fingerprint</span>
                    </li>
                    <li class="flex items-start gap-2.5">
                        <span class="mt-2 h-1 w-1 shrink-0 rounded-full bg-[#5a7300] dark:bg-[#cafd00]" aria-hidden="true"></span>
                        <span>Check-in timestamps</span>
                    </li>
                </ul>
            </div>

            {{-- How we protect --}}
            <div class="border-b border-black/[0.08] p-5 sm:border-b-0 sm:border-r sm:p-6 dark:border-white/[0.08]">
                <div class="mb-3 flex items-center gap-2.5">
                    <x-phosphor-shield-check class="h-[18px] w-[18px] shrink-0 text-emerald-600 dark:text-emerald-400" aria-hidden="true" />
                    <h2 class="consent-font-display text-sm font-semibold tracking-[-0.01em] text-[#141412] sm:text-[0.9375rem] dark:text-white">
                        How we protect your data
                    </h2>
                </div>
                <ul class="space-y-2 text-sm leading-relaxed text-[#4b4a46] dark:text-[#c9c7c3]">
                    <li class="flex items-start gap-2.5">
                        <span class="mt-2 h-1 w-1 shrink-0 rounded-full bg-emerald-600 dark:bg-emerald-400" aria-hidden="true"></span>
                        <span>All biometric data is encrypted at rest</span>
                    </li>
                    <li class="flex items-start gap-2.5">
                        <span class="mt-2 h-1 w-1 shrink-0 rounded-full bg-emerald-600 dark:bg-emerald-400" aria-hidden="true"></span>
                        <span>Data is never sold to third parties</span>
                    </li>
                    <li class="flex items-start gap-2.5">
                        <span class="mt-2 h-1 w-1 shrink-0 rounded-full bg-emerald-600 dark:bg-emerald-400" aria-hidden="true"></span>
                        <span>Only used for gym access purposes</span>
                    </li>
                </ul>
            </div>

            {{-- Your rights --}}
            <div class="p-5 sm:p-6">
                <div class="mb-3 flex items-center gap-2.5">
                    <x-phosphor-scales class="h-[18px] w-[18px] shrink-0 text-emerald-600 dark:text-emerald-400" aria-hidden="true" />
                    <h2 class="consent-font-display text-sm font-semibold tracking-[-0.01em] text-[#141412] sm:text-[0.9375rem] dark:text-white">
                        Your rights
                    </h2>
                </div>
                <ul class="space-y-2 text-sm leading-relaxed text-[#4b4a46] dark:text-[#c9c7c3]">
                    <li class="flex items-start gap-2.5">
                        <span class="mt-2 h-1 w-1 shrink-0 rounded-full bg-emerald-600 dark:bg-emerald-400" aria-hidden="true"></span>
                        <span>Withdraw consent at any time — contact reception</span>
                    </li>
                    <li class="flex items-start gap-2.5">
                        <span class="mt-2 h-1 w-1 shrink-0 rounded-full bg-emerald-600 dark:bg-emerald-400" aria-hidden="true"></span>
                        <span>Request deletion of all biometric data</span>
                    </li>
                    <li class="flex items-start gap-2.5">
                        <span class="mt-2 h-1 w-1 shrink-0 rounded-full bg-emerald-600 dark:bg-emerald-400" aria-hidden="true"></span>
                        <span>
                            Opt out without affecting your {{ $isStaff ? 'staff access' : 'gym membership' }}
                        </span>
                    </li>
                </ul>
            </div>
        </section>

        {{-- Consent Authorization & Action Footer --}}
        <section class="border-t border-black/[0.08] bg-[#f8f9f5] px-5 py-6 sm:px-8 sm:py-7 dark:border-white/[0.08] dark:bg-[#191918]">
            <form
                id="biometric-consent-form"
                method="POST"
                action="{{ route('biometric.consent.store', request()->query()) }}"
                class="space-y-4"
            >
                @csrf

                @if ($isStaff)
                    <input type="hidden" name="staff_user_id" value="{{ $staff->id }}">
                    <input type="hidden" name="gym_id" value="{{ $gym->id }}">
                @else
                    <input type="hidden" name="gym_member_id" value="{{ $gymMember->id }}">
                    <input type="hidden" name="gym_id" value="{{ $gymMember->gym_id }}">
                @endif

                @if ($generalErrors->isNotEmpty())
                    <div
                        role="alert"
                        class="flex items-start gap-3 rounded-xl border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-400/30 dark:bg-red-500/[0.09] dark:text-red-100"
                    >
                        <x-phosphor-warning-circle class="mt-0.5 h-4.5 w-4.5 shrink-0 text-red-600 dark:text-red-400" aria-hidden="true" />
                        <div class="space-y-1">
                            @foreach ($generalErrors as $error)
                                <p>{{ $error }}</p>
                            @endforeach
                        </div>
                    </div>
                @endif

                <div>
                    <label
                        for="consent-checkbox"
                        class="group flex min-h-[48px] cursor-pointer items-start gap-3.5 rounded-xl border border-black/[0.14] bg-white p-4 transition-colors duration-150 hover:border-black/30 focus-within:border-[#5a7300] focus-within:ring-2 focus-within:ring-[#5a7300]/25 has-[:checked]:border-[#5a7300] has-[:checked]:bg-[#cafd00]/20 @error('consented') border-red-500/60 dark:border-red-400/50 @enderror sm:p-5 dark:border-white/[0.12] dark:bg-[#111110] dark:hover:border-white/25 dark:focus-within:border-[#cafd00]/70 dark:focus-within:ring-[#cafd00]/30 dark:has-[:checked]:border-[#cafd00]/55 dark:has-[:checked]:bg-[#cafd00]/[0.05]"
                    >
                        <span class="relative mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center">
                            <input
                                type="checkbox"
                                name="consented"
                                id="consent-checkbox"
                                value="1"
                                required
                                @checked(old('consented'))
                                aria-describedby="consent-declaration-text consent-status-hint"
                                class="peer h-5 w-5 cursor-pointer appearance-none rounded-[6px] border border-black/30 bg-white transition-colors duration-150 checked:border-[#4a5e00] checked:bg-[#cafd00] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4a5e00] focus-visible:ring-offset-2 focus-visible:ring-offset-white dark:border-white/30 dark:bg-[#0e0e0e] dark:checked:border-[#cafd00] dark:checked:bg-[#cafd00] dark:focus-visible:ring-[#cafd00] dark:focus-visible:ring-offset-[#111110]"
                            >
                            <x-phosphor-check
                                class="pointer-events-none absolute h-3.5 w-3.5 text-[#141a00] opacity-0 transition-opacity duration-150 peer-checked:opacity-100"
                                aria-hidden="true"
                            />
                        </span>

                        <span id="consent-declaration-text" class="text-sm leading-relaxed text-[#2c2b28] dark:text-[#e3e2de]">
                            I have read and understood the above information. I consent to
                            <strong class="font-semibold text-[#141412] dark:text-white">{{ $gym->name }}</strong>
                            collecting and processing my biometric data for gym access purposes.
                            I understand I can withdraw this consent at any time.
                        </span>
                    </label>

                    @error('consented')
                        <p class="mt-2 flex items-center gap-1.5 text-sm font-medium text-red-700 dark:text-red-300" role="alert">
                            <x-phosphor-warning-circle class="h-4 w-4 shrink-0 text-red-600 dark:text-red-400" aria-hidden="true" />
                            <span>{{ $message }}</span>
                        </p>
                    @enderror
                </div>

                <div class="space-y-2.5 pt-1">
                    <button
                        type="submit"
                        id="submit-btn"
                        disabled
                        class="consent-font-display inline-flex min-h-[50px] w-full cursor-pointer items-center justify-center gap-2 rounded-xl border border-[#8eb300] bg-[#cafd00] px-6 py-3.5 text-sm font-bold tracking-wide text-[#141a00] shadow-[0_8px_20px_-8px_rgba(120,155,0,0.45)] transition-all duration-150 hover:bg-[#bee800] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4a5e00] focus-visible:ring-offset-2 focus-visible:ring-offset-[#f8f9f5] active:scale-[0.99] disabled:cursor-not-allowed disabled:border-black/[0.08] disabled:bg-[#e7e8e3] disabled:text-[#666560] disabled:shadow-none dark:border-transparent dark:shadow-[0_8px_24px_-8px_rgba(202,253,0,0.45)] dark:hover:bg-[#d8ff42] dark:focus-visible:ring-[#cafd00] dark:focus-visible:ring-offset-[#191918] dark:disabled:border-white/[0.08] dark:disabled:bg-[#232321] dark:disabled:text-[#9c9a96] dark:disabled:shadow-none"
                    >
                        <x-phosphor-check id="submit-btn-check" class="h-5 w-5 shrink-0" aria-hidden="true" />
                        <svg
                            id="submit-btn-spinner"
                            class="consent-spinner hidden h-4.5 w-4.5 shrink-0"
                            viewBox="0 0 24 24"
                            fill="none"
                            aria-hidden="true"
                        >
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" />
                            <path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z" />
                        </svg>
                        <span id="submit-btn-label">Give Consent</span>
                    </button>

                    <p
                        id="consent-status-hint"
                        aria-live="polite"
                        class="text-center text-xs text-[#595854] dark:text-[#9e9c99]"
                    >
                        Confirm the declaration above to enable submission.
                    </p>
                </div>
            </form>
        </section>
    </article>

    <script>
        (function () {
            const checkbox = document.getElementById('consent-checkbox');
            const submitBtn = document.getElementById('submit-btn');
            const submitLabel = document.getElementById('submit-btn-label');
            const submitCheck = document.getElementById('submit-btn-check');
            const submitSpinner = document.getElementById('submit-btn-spinner');
            const statusHint = document.getElementById('consent-status-hint');
            const form = document.getElementById('biometric-consent-form');

            if (!checkbox || !submitBtn || !form) {
                return;
            }

            const syncButtonState = () => {
                const ready = checkbox.checked;
                submitBtn.disabled = !ready;
                submitBtn.removeAttribute('aria-busy');

                if (submitLabel) {
                    submitLabel.textContent = 'Give Consent';
                }
                if (submitCheck) {
                    submitCheck.classList.remove('hidden');
                }
                if (submitSpinner) {
                    submitSpinner.classList.add('hidden');
                }
                if (statusHint) {
                    statusHint.textContent = ready
                        ? 'Ready to record your biometric consent.'
                        : 'Confirm the declaration above to enable submission.';
                }
            };

            syncButtonState();
            checkbox.addEventListener('change', syncButtonState);
            window.addEventListener('pageshow', syncButtonState);

            form.addEventListener('submit', () => {
                if (!checkbox.checked) {
                    return;
                }
                submitBtn.disabled = true;
                submitBtn.setAttribute('aria-busy', 'true');
                if (submitCheck) {
                    submitCheck.classList.add('hidden');
                }
                if (submitSpinner) {
                    submitSpinner.classList.remove('hidden');
                }
                if (submitLabel) {
                    submitLabel.textContent = 'Recording Consent...';
                }
            });
        })();
    </script>
</x-consent.biometric-layout>
