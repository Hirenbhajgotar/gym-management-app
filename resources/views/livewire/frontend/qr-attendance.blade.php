<div class="min-h-dvh flex flex-col justify-between bg-[#FBFAF6] text-on-surface font-body antialiased px-4 py-6 sm:px-6 sm:py-10">
    <style>
        @keyframes qr-pass-nudge {
            0%, 100% { transform: translateX(0); }
            22% { transform: translateX(-6px); }
            48% { transform: translateX(5px); }
            74% { transform: translateX(-3px); }
        }
        .qr-pass-shake {
            animation: qr-pass-nudge 0.42s cubic-bezier(0.22, 1, 0.36, 1);
        }
        #phoneNumber:focus-visible,
        #otp:focus-visible {
            outline: none;
        }
        @media (prefers-reduced-motion: reduce) {
            .qr-pass-shake,
            .stamp-in {
                animation: none !important;
            }
        }
    </style>

    @php
        $gymName = $gym->name ?? 'Gym';
        $isSuccess = $showResult && ! empty($result['success']);
        $isAlready = $isSuccess && (! empty($result['already_checked_in']) || ! empty($result['already_checked_out']));
        $isFreshSuccess = $isSuccess && ! $isAlready;
        $isFailure = $showResult && ! $isSuccess;
        $attendanceTime = $isCheckout
            ? ($result['attendance']->check_out_time ?? null)
            : ($result['attendance']->check_in_time ?? null);
    @endphp

    {{-- Minimal Gym Header --}}
    <header class="w-full max-w-md mx-auto flex items-center justify-between gap-3">
        <div class="flex items-center gap-2.5 min-w-0">
            @if (! empty($gym?->logo))
                <img
                    src="{{ Storage::url($gym->logo) }}"
                    alt="{{ $gymName }} logo"
                    class="h-9 w-9 shrink-0 rounded-xl border border-outline bg-surface object-cover"
                >
            @else
                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-primary font-headline text-sm font-extrabold text-primary-container" aria-hidden="true">
                    {{ mb_strtoupper(mb_substr($gymName, 0, 1)) }}
                </div>
            @endif
            <span class="truncate font-headline text-base font-bold tracking-tight text-primary">
                {{ $gymName }}
            </span>
        </div>

        <span class="shrink-0 inline-flex items-center gap-1.5 text-xs font-semibold text-on-surface-variant">
            <span class="h-2 w-2 rounded-full {{ $isCheckout ? 'bg-primary' : 'bg-primary-container ring-1 ring-primary/30' }}" aria-hidden="true"></span>
            <span>{{ $isCheckout ? 'Check out' : 'Check in' }}</span>
        </span>
    </header>

    {{-- Centerpiece: Horizontal Mobile Turnstile Pass --}}
    <main class="w-full max-w-md mx-auto my-8">
        <article
            wire:key="qr-pass-{{ $showResult ? ($isFailure ? 'fail' : ($isAlready ? 'already' : 'ok')) : ($otpSent ? 'otp' : 'phone') }}"
            class="relative overflow-hidden rounded-[28px] border border-outline bg-surface shadow-[0_24px_60px_-34px_rgba(22,53,31,0.32)] {{ $isFailure ? 'qr-pass-shake' : '' }}"
        >
            @if ($showResult)
                {{-- RESULT PASS --}}
                @if ($isFreshSuccess)
                    {{-- Fresh Check-In / Check-Out Success --}}
                    <div class="bg-primary p-7 sm:p-8 text-[#FBFAF6]">
                        <div class="flex items-start justify-between gap-4">
                            <div class="mt-1 h-2.5 w-12 rounded-full bg-[#FBFAF6]/20 ring-1 ring-inset ring-white/15" aria-hidden="true"></div>
                            <div
                                aria-hidden="true"
                                class="stamp-in flex h-20 w-20 shrink-0 flex-col items-center justify-center rounded-full border-2 border-primary-container text-primary-container"
                            >
                                <span class="material-symbols-outlined text-2xl">check</span>
                                <span class="font-headline text-xs font-extrabold uppercase tracking-wide">
                                    {{ $isCheckout ? 'Out' : 'In' }}
                                </span>
                            </div>
                        </div>

                        <div class="mt-6 space-y-2">
                            <h1 class="font-headline text-3xl font-extrabold tracking-tight text-[#FBFAF6]">
                                {{ $isCheckout ? 'Checked out' : 'Checked in' }}<span class="text-primary-container">.</span>
                            </h1>
                            <p class="text-base leading-relaxed text-[#FBFAF6]/80">
                                {{ $result['message'] ?? ($isCheckout ? 'See you next session.' : 'Enjoy your workout.') }}
                            </p>
                        </div>

                        @if ($attendanceTime)
                            <div class="mt-6 flex items-center justify-between gap-4 border-t border-white/15 pt-4 text-sm">
                                <span class="text-[#FBFAF6]/65">{{ $isCheckout ? 'Exit time' : 'Entry time' }}</span>
                                <span class="font-headline font-bold text-primary-container tabular-nums">
                                    {{ $attendanceTime->format('j M Y · g:i A') }}
                                </span>
                            </div>
                        @endif
                    </div>
                @elseif ($isAlready)
                    {{-- Already Checked In / Checked Out --}}
                    <div class="bg-primary p-7 sm:p-8 text-[#FBFAF6]">
                        <div class="flex items-start justify-between gap-4">
                            <div class="mt-1 h-2.5 w-12 rounded-full bg-[#FBFAF6]/20 ring-1 ring-inset ring-white/15" aria-hidden="true"></div>
                            <span class="inline-flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-warning-container text-warning" aria-hidden="true">
                                <span class="material-symbols-outlined text-2xl">schedule</span>
                            </span>
                        </div>

                        <div class="mt-6 space-y-2">
                            <h1 class="font-headline text-3xl font-extrabold tracking-tight text-[#FBFAF6]">
                                {{ ! empty($result['already_checked_out']) ? 'Already checked out' : 'Already checked in' }}
                            </h1>
                            <p class="text-base leading-relaxed text-[#FBFAF6]/80">
                                {{ $result['message'] ?? 'Your attendance for today is already recorded.' }}
                            </p>
                        </div>
                    </div>
                @else
                    {{-- Failure / Access Denied --}}
                    <div class="bg-manual-surface p-7 sm:p-8 text-manual-ink border-b border-manual-border">
                        <div class="flex items-start justify-between gap-4">
                            <span class="inline-flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-surface border border-manual-border text-error" aria-hidden="true">
                                <span class="material-symbols-outlined text-2xl">close</span>
                            </span>
                        </div>

                        <div class="mt-6 space-y-2">
                            <h1 class="font-headline text-3xl font-extrabold tracking-tight text-manual-ink">
                                {{ $isCheckout ? 'Check-out failed' : 'Check-in failed' }}
                            </h1>
                            <p class="text-base leading-relaxed text-manual-ink/85">
                                {{ $result['message'] ?? 'Something went wrong. Please try again.' }}
                            </p>
                        </div>
                    </div>
                @endif

                {{-- Result Action Band --}}
                <div class="bg-surface p-6 sm:p-7">
                    <button
                        type="button"
                        wire:click="resetForm"
                        wire:loading.attr="disabled"
                        wire:target="resetForm"
                        class="w-full inline-flex items-center justify-center gap-2 rounded-full bg-primary hover:bg-primary-dim text-white font-headline font-bold text-base py-3.5 px-6 active:scale-[0.985] transition-all cursor-pointer disabled:opacity-70 disabled:cursor-not-allowed"
                    >
                        <span wire:loading.remove wire:target="resetForm">
                            {{ $isFailure ? 'Try again' : 'Done' }}
                        </span>
                        <span wire:loading.inline-flex wire:target="resetForm" class="items-center gap-2">
                            <svg class="h-4 w-4 animate-spin text-primary-container" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                            </svg>
                            <span>Resetting…</span>
                        </span>
                    </button>
                </div>
            @else
                {{-- FORM PASS (Phone Entry or OTP Verification) --}}
                <div class="relative bg-primary p-7 sm:p-8 text-[#FBFAF6] border-b border-dashed border-white/20">
                    <div class="flex items-center justify-between gap-4">
                        <div class="h-2.5 w-12 rounded-full bg-[#FBFAF6]/20 ring-1 ring-inset ring-white/15" aria-hidden="true"></div>
                        <span class="inline-flex h-10 w-10 items-center justify-center rounded-xl bg-white/10 text-primary-container" aria-hidden="true">
                            <span class="material-symbols-outlined text-xl">
                                {{ $otpSent ? 'mark_chat_read' : ($isCheckout ? 'logout' : 'login') }}
                            </span>
                        </span>
                    </div>

                    <div class="mt-6 space-y-1.5">
                        <h1 class="font-headline text-3xl font-extrabold tracking-tight text-[#FBFAF6]">
                            @if ($otpSent)
                                Enter code
                            @else
                                {{ $isCheckout ? 'Check out' : 'Check in' }}
                            @endif
                        </h1>
                        <p class="text-sm sm:text-base leading-relaxed text-[#FBFAF6]/75">
                            @if ($otpSent)
                                Sent to <strong class="font-semibold text-[#FBFAF6] tabular-nums">{{ $phoneNumber }}</strong> on WhatsApp.
                            @else
                                Enter your registered phone number to {{ $isCheckout ? 'log your departure' : 'record your visit' }}.
                            @endif
                        </p>
                    </div>

                    {{-- Perforation notches on seam --}}
                    <span class="pointer-events-none absolute -bottom-3 -left-3 h-6 w-6 rounded-full bg-[#FBFAF6]" aria-hidden="true"></span>
                    <span class="pointer-events-none absolute -bottom-3 -right-3 h-6 w-6 rounded-full bg-[#FBFAF6]" aria-hidden="true"></span>
                </div>

                <div class="bg-surface p-7 sm:p-8">
                    @if ($otpSent)
                        {{-- OTP Verification Form --}}
                        <form wire:submit.prevent="verifyOtp" class="space-y-5" novalidate>
                            <div class="space-y-2">
                                <label for="otp" class="block text-sm font-semibold text-on-surface">
                                    6-digit verification code
                                </label>
                                <input
                                    type="text"
                                    id="otp"
                                    wire:model="otp"
                                    inputmode="numeric"
                                    autocomplete="one-time-code"
                                    placeholder="000000"
                                    maxlength="6"
                                    autofocus
                                    @error('otp') aria-invalid="true" aria-describedby="otp-error" @enderror
                                    class="w-full rounded-2xl border bg-surface-container-lowest px-4 py-3.5 text-center font-headline text-2xl font-bold tracking-[0.35em] text-primary placeholder:text-on-surface-variant/40 tabular-nums transition-colors focus:bg-surface focus:outline-none focus-visible:outline-none focus:ring-2 {{ $errors->has('otp') ? 'border-error focus:border-error focus:ring-error/20' : 'border-outline hover:border-primary/40 focus:border-primary focus:ring-primary/15' }}"
                                >
                                @error('otp')
                                    <p id="otp-error" role="alert" class="text-sm font-medium text-error pt-0.5">
                                        {{ $message }}
                                    </p>
                                @enderror
                                <p class="text-xs text-on-surface-variant">
                                    Code expires in 5 minutes. Check WhatsApp for your code.
                                </p>
                            </div>

                            <button
                                type="submit"
                                wire:loading.attr="disabled"
                                wire:target="verifyOtp"
                                class="group w-full flex items-center justify-center gap-2.5 rounded-full bg-primary hover:bg-primary-dim text-white font-headline font-bold text-base py-3.5 px-6 active:scale-[0.985] transition-all cursor-pointer disabled:opacity-70 disabled:cursor-not-allowed"
                            >
                                <span wire:loading.remove wire:target="verifyOtp" class="inline-flex items-center gap-2.5">
                                    <span class="h-2 w-2 rounded-full bg-primary-container transition-transform duration-200 group-hover:scale-125" aria-hidden="true"></span>
                                    <span>Verify &amp; {{ $isCheckout ? 'check out' : 'check in' }}</span>
                                </span>
                                <span wire:loading.inline-flex wire:target="verifyOtp" class="items-center gap-2">
                                    <svg class="h-4 w-4 animate-spin text-primary-container" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                    </svg>
                                    <span>Verifying…</span>
                                </span>
                            </button>

                            <button
                                type="button"
                                wire:click="resetForm"
                                class="w-full py-1 text-center text-sm font-medium text-on-surface-variant hover:text-primary transition-colors cursor-pointer"
                            >
                                Use a different phone number
                            </button>
                        </form>
                    @else
                        {{-- Phone Number Form --}}
                        <form wire:submit.prevent="sendOtp" class="space-y-5" novalidate>
                            <div class="space-y-2">
                                <label for="phoneNumber" class="block text-sm font-semibold text-on-surface">
                                    Phone number
                                </label>
                                <input
                                    type="tel"
                                    id="phoneNumber"
                                    wire:model="phoneNumber"
                                    inputmode="tel"
                                    autocomplete="tel"
                                    placeholder="+91 98765 43210"
                                    autofocus
                                    @error('phoneNumber') aria-invalid="true" aria-describedby="phone-error" @enderror
                                    class="w-full rounded-2xl border bg-surface-container-lowest px-4 py-3.5 text-base font-medium text-on-surface placeholder:text-on-surface-variant/55 tabular-nums transition-colors focus:bg-surface focus:outline-none focus-visible:outline-none focus:ring-2 {{ $errors->has('phoneNumber') ? 'border-error focus:border-error focus:ring-error/20' : 'border-outline hover:border-primary/40 focus:border-primary focus:ring-primary/15' }}"
                                >
                                @error('phoneNumber')
                                    <p id="phone-error" role="alert" class="text-sm font-medium text-error pt-0.5">
                                        {{ $message }}
                                    </p>
                                @enderror
                                @if ($useOtpFlow)
                                    <p class="text-xs text-on-surface-variant">
                                        We'll send a verification code to your WhatsApp.
                                    </p>
                                @endif
                            </div>

                            <button
                                type="submit"
                                wire:loading.attr="disabled"
                                wire:target="sendOtp"
                                class="group w-full flex items-center justify-center gap-2.5 rounded-full bg-primary hover:bg-primary-dim text-white font-headline font-bold text-base py-3.5 px-6 active:scale-[0.985] transition-all cursor-pointer disabled:opacity-70 disabled:cursor-not-allowed"
                            >
                                <span wire:loading.remove wire:target="sendOtp" class="inline-flex items-center gap-2.5">
                                    <span class="h-2 w-2 rounded-full bg-primary-container transition-transform duration-200 group-hover:scale-125" aria-hidden="true"></span>
                                    <span>
                                        @if ($useOtpFlow)
                                            Send code
                                        @elseif ($isCheckout)
                                            Check out
                                        @else
                                            Check in
                                        @endif
                                    </span>
                                </span>
                                <span wire:loading.inline-flex wire:target="sendOtp" class="items-center gap-2">
                                    <svg class="h-4 w-4 animate-spin text-primary-container" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                    </svg>
                                    <span>Processing…</span>
                                </span>
                            </button>
                        </form>
                    @endif
                </div>
            @endif
        </article>
    </main>

    {{-- Minimal Footer --}}
    <footer class="w-full max-w-md mx-auto text-center text-xs text-on-surface-variant">
        Having trouble? Ask the front desk for help.
    </footer>
</div>
