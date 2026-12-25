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
    <style>
        @keyframes consent-stamp-pop {
            0% { transform: scale(0.92); }
            55% { transform: scale(1.06); }
            100% { transform: scale(1); }
        }
        @keyframes consent-card-in {
            from { opacity: 0; transform: translateY(8px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .consent-card-enter {
            animation: consent-card-in 0.45s cubic-bezier(0.16, 1, 0.3, 1) both;
        }
        .consent-stamp-ready {
            animation: consent-stamp-pop 0.35s cubic-bezier(0.16, 1, 0.3, 1) both;
        }
        #consent-checkbox:focus-visible {
            outline: none;
        }
        @media (prefers-reduced-motion: reduce) {
            .consent-card-enter,
            .consent-stamp-ready {
                animation: none !important;
            }
        }
    </style>

    <article class="consent-card-enter overflow-hidden rounded-3xl border border-outline bg-surface shadow-[0_20px_50px_-32px_rgba(22,53,31,0.28)]">
        {{-- Header: Personal Greeting & Tactile Biometric Stamp --}}
        <header class="border-b border-outline px-6 py-7 sm:px-9 sm:py-8">
            <div class="flex flex-col-reverse gap-5 sm:flex-row sm:items-start sm:justify-between sm:gap-6">
                <div class="min-w-0 space-y-3">
                    <h1 class="consent-font-display text-2xl font-extrabold tracking-tight text-primary sm:text-3xl">
                        Biometric access consent
                    </h1>

                    <p class="max-w-lg text-sm leading-relaxed text-on-surface-variant sm:text-base">
                        Hi <strong class="font-semibold text-on-surface">{{ $recipientName }}</strong>,
                        <strong class="font-semibold text-on-surface">{{ $gym->name }}</strong>
                        would like to use your face scan or fingerprint for contactless entry. Review the summary below — opting out never affects your {{ $isStaff ? 'staff access' : 'gym membership' }}.
                    </p>

                    <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1 pt-0.5 text-xs font-medium text-on-surface-variant">
                        <span class="text-primary">{{ $isStaff ? 'Staff authorization' : 'Member authorization' }}</span>
                        @if (! empty($consentVersion))
                            <span aria-hidden="true">&middot;</span>
                            <span class="consent-tabular">Policy v{{ $consentVersion }}</span>
                        @endif
                    </div>
                </div>

                {{-- Tactile Biometric Stamp (responds when the declaration box is checked) --}}
                <div
                    id="consent-stamp"
                    aria-hidden="true"
                    data-state="idle"
                    class="relative flex h-16 w-16 shrink-0 items-center justify-center rounded-2xl border border-outline bg-surface-container-low text-primary transition-colors duration-200 data-[state=ready]:border-primary/20 data-[state=ready]:bg-primary-container data-[state=ready]:text-primary"
                >
                    <x-phosphor-fingerprint class="h-8 w-8" />
                    <span
                        id="consent-stamp-badge"
                        class="absolute -right-1.5 -bottom-1.5 flex h-6 w-6 scale-75 items-center justify-center rounded-full border-2 border-surface bg-primary text-primary-container opacity-0 transition-all duration-200"
                    >
                        <x-phosphor-check class="h-3.5 w-3.5" />
                    </span>
                </div>
            </div>
        </header>

        {{-- Ruled Disclosure Ledger --}}
        <section aria-label="Biometric data policy overview" class="px-6 sm:px-9">
            <dl class="divide-y divide-outline">
                <div class="grid grid-cols-1 gap-1.5 py-5 sm:grid-cols-12 sm:gap-6">
                    <dt class="flex items-center gap-2.5 text-sm font-semibold text-primary sm:col-span-4">
                        <x-phosphor-door-open class="h-5 w-5 shrink-0 text-primary" aria-hidden="true" />
                        <span>Why we ask</span>
                    </dt>
                    <dd class="text-sm leading-relaxed text-on-surface-variant sm:col-span-8">
                        Fast, contactless gym check-in and secure door access control.
                    </dd>
                </div>

                <div class="grid grid-cols-1 gap-1.5 py-5 sm:grid-cols-12 sm:gap-6">
                    <dt class="flex items-center gap-2.5 text-sm font-semibold text-primary sm:col-span-4">
                        <x-phosphor-scan class="h-5 w-5 shrink-0 text-primary" aria-hidden="true" />
                        <span>What we collect</span>
                    </dt>
                    <dd class="text-sm leading-relaxed text-on-surface-variant sm:col-span-8">
                        Your face scan and/or fingerprint, along with check-in timestamps.
                    </dd>
                </div>

                <div class="grid grid-cols-1 gap-1.5 py-5 sm:grid-cols-12 sm:gap-6">
                    <dt class="flex items-center gap-2.5 text-sm font-semibold text-primary sm:col-span-4">
                        <x-phosphor-shield-check class="h-5 w-5 shrink-0 text-primary" aria-hidden="true" />
                        <span>How it's protected</span>
                    </dt>
                    <dd class="text-sm leading-relaxed text-on-surface-variant sm:col-span-8">
                        Encrypted at rest, used only for gym access, and never sold to third parties.
                    </dd>
                </div>

                <div class="grid grid-cols-1 gap-1.5 py-5 sm:grid-cols-12 sm:gap-6">
                    <dt class="flex items-center gap-2.5 text-sm font-semibold text-primary sm:col-span-4">
                        <x-phosphor-scales class="h-5 w-5 shrink-0 text-primary" aria-hidden="true" />
                        <span>Your rights</span>
                    </dt>
                    <dd class="text-sm leading-relaxed text-on-surface-variant sm:col-span-8">
                        Withdraw consent or request deletion of all biometric data anytime through reception — without affecting your {{ $isStaff ? 'staff access' : 'gym membership' }}.
                    </dd>
                </div>
            </dl>
        </section>

        {{-- Authorization & Action Footer --}}
        <section class="border-t border-outline bg-surface-container-low px-6 py-6 sm:px-9 sm:py-7">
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
                        class="flex items-start gap-3 rounded-2xl border border-error/25 bg-error-container px-4 py-3 text-sm text-on-error-container"
                    >
                        <x-phosphor-warning-circle class="mt-0.5 h-5 w-5 shrink-0 text-error" aria-hidden="true" />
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
                        class="group flex min-h-14 cursor-pointer items-start gap-3.5 rounded-2xl border border-outline bg-surface p-4 transition-colors duration-150 hover:border-primary/40 focus-within:border-primary focus-within:ring-2 focus-within:ring-primary/15 has-[:checked]:border-primary has-[:checked]:bg-lime-wash @error('consented') border-error/60 @enderror sm:p-5"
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
                                class="peer h-5 w-5 cursor-pointer appearance-none rounded-md border border-on-surface-variant/45 bg-surface transition-colors duration-150 checked:border-primary checked:bg-primary focus:outline-none"
                            >
                            <x-phosphor-check
                                class="pointer-events-none absolute h-3.5 w-3.5 scale-75 text-primary-container opacity-0 transition-all duration-150 peer-checked:scale-100 peer-checked:opacity-100"
                                aria-hidden="true"
                            />
                        </span>

                        <span id="consent-declaration-text" class="text-sm leading-relaxed text-on-surface">
                            I have read and understood the summary above. I consent to
                            <strong class="font-semibold text-primary">{{ $gym->name }}</strong>
                            collecting and processing my biometric data for gym access purposes.
                            I can withdraw this consent at any time.
                        </span>
                    </label>

                    @error('consented')
                        <p class="mt-2 flex items-center gap-1.5 text-sm font-medium text-error" role="alert">
                            <x-phosphor-warning-circle class="h-4 w-4 shrink-0 text-error" aria-hidden="true" />
                            <span>{{ $message }}</span>
                        </p>
                    @enderror
                </div>

                <div class="space-y-2.5 pt-1">
                    <button
                        type="submit"
                        id="submit-btn"
                        disabled
                        class="consent-font-display inline-flex min-h-12 w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-primary px-6 py-3.5 text-sm font-bold tracking-wide text-white transition-all duration-150 hover:bg-primary-dim focus:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 focus-visible:ring-offset-surface-container-low active:scale-[0.985] disabled:cursor-not-allowed disabled:border disabled:border-outline disabled:bg-surface-container-high disabled:text-on-surface-variant"
                    >
                        <x-phosphor-check id="submit-btn-check" class="h-5 w-5 shrink-0 text-primary-container" aria-hidden="true" />
                        <svg
                            id="submit-btn-spinner"
                            class="consent-spinner hidden h-5 w-5 shrink-0 text-primary-container"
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
                        class="text-center text-xs text-on-surface-variant"
                    >
                        Tick the box above when you're ready to confirm.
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
            const stamp = document.getElementById('consent-stamp');
            const stampBadge = document.getElementById('consent-stamp-badge');
            const form = document.getElementById('biometric-consent-form');

            if (!checkbox || !submitBtn || !form) {
                return;
            }

            const syncState = (animateStamp) => {
                const ready = checkbox.checked;
                submitBtn.disabled = !ready;
                submitBtn.removeAttribute('aria-busy');

                if (submitLabel) {
                    submitLabel.textContent = 'Give Consent';
                }
                if (submitCheck) {
                    submitCheck.classList.remove('hidden');
                    submitCheck.classList.toggle('text-primary-container', ready);
                    submitCheck.classList.toggle('text-on-surface-variant', !ready);
                }
                if (submitSpinner) {
                    submitSpinner.classList.add('hidden');
                }
                if (statusHint) {
                    statusHint.textContent = ready
                        ? 'Ready — tap Give Consent to record your confirmation.'
                        : "Tick the box above when you're ready to confirm.";
                }
                if (stamp) {
                    stamp.setAttribute('data-state', ready ? 'ready' : 'idle');
                    stamp.classList.remove('consent-stamp-ready');
                    if (ready && animateStamp) {
                        void stamp.offsetWidth;
                        stamp.classList.add('consent-stamp-ready');
                    }
                }
                if (stampBadge) {
                    stampBadge.classList.toggle('opacity-100', ready);
                    stampBadge.classList.toggle('scale-100', ready);
                    stampBadge.classList.toggle('opacity-0', !ready);
                    stampBadge.classList.toggle('scale-75', !ready);
                }
            };

            syncState(false);
            checkbox.addEventListener('change', () => syncState(true));
            window.addEventListener('pageshow', () => syncState(false));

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
