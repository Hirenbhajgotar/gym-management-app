<?php

use Illuminate\Support\Facades\Password;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.blank', ['title' => 'Forgot Password | Fluxfitness | Gym Software | CRM, Billing, Member Tracking'])] class extends Component
{
    public string $email = '';

    /**
     * Send a password reset link to the provided email address.
     */
    public function sendPasswordResetLink(): void
    {
        $this->validate([
            'email' => ['required', 'string', 'email'],
        ]);

        Password::sendResetLink($this->only('email'));

        session()->flash('status', __('A reset link will be sent if the account exists.'));
    }
}; ?>

<div
    class="min-h-screen flex flex-col justify-between bg-[#FBFAF6] text-on-surface font-body antialiased px-4 py-6 sm:px-8 sm:py-8"
    x-data="{
        emailPreview: @js($email),
        get passInitials() {
            const raw = (this.emailPreview || '').split('@')[0].trim();
            if (!raw) return '';
            const parts = raw.split(/[._\-+]+/).filter(Boolean);
            if (parts.length >= 2) return (parts[0][0] + parts[1][0]).toUpperCase();
            return raw.slice(0, 2).toUpperCase();
        },
        get hasEmail() {
            return (this.emailPreview || '').trim().length > 0;
        },
        get looksLikeEmail() {
            return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test((this.emailPreview || '').trim());
        },
        get passHandle() {
            const trimmed = (this.emailPreview || '').trim();
            if (!trimmed) return 'Enter your email to prepare slip';
            return trimmed.length > 26 ? trimmed.slice(0, 24) + '…' : trimmed;
        }
    }"
>
    <style>
        @keyframes pass-nudge {
            0%, 100% { transform: translateX(0); }
            22% { transform: translateX(-6px); }
            48% { transform: translateX(5px); }
            74% { transform: translateX(-3px); }
        }
        @keyframes pass-arrive {
            from { opacity: 0; transform: translateY(10px) scale(0.99); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }
        .pass-shell {
            animation: pass-arrive 0.5s cubic-bezier(0.16, 1, 0.3, 1) both;
        }
        .pass-error-shake {
            animation: pass-nudge 0.42s cubic-bezier(0.22, 1, 0.36, 1);
        }
        #email:focus-visible {
            outline: none;
        }
        @media (prefers-reduced-motion: reduce) {
            .pass-shell,
            .pass-error-shake {
                animation: none !important;
            }
        }
    </style>

    <!-- Minimal Top Bar -->
    <header class="w-full max-w-4xl mx-auto flex items-center justify-between gap-4">
        <a href="{{ route('home') }}" wire:navigate class="group inline-flex items-center gap-2 shrink-0 rounded-full focus-visible:outline-2 focus-visible:outline-primary focus-visible:outline-offset-4">
            <span class="material-symbols-outlined filled text-2xl sm:text-3xl text-primary transition-transform duration-300 group-hover:rotate-12" aria-hidden="true">all_inclusive</span>
            <span class="font-headline font-extrabold text-xl sm:text-2xl tracking-tight text-primary">FluxFitness<span class="text-primary-fixed-dim">.</span></span>
        </a>

        <a href="{{ route('login') }}" wire:navigate class="inline-flex items-center gap-1.5 text-sm font-medium text-on-surface-variant hover:text-primary transition-colors">
            <span class="material-symbols-outlined text-lg" aria-hidden="true">arrow_back</span>
            <span>Back to sign in</span>
        </a>
    </header>

    <!-- Centerpiece: Perforated Reset Pass -->
    <main class="w-full max-w-4xl mx-auto my-8 sm:my-12">
        <div
            wire:key="reset-pass-{{ $errors->any() ? 'err-' . md5($errors->first()) : (session('status') ? 'sent' : 'ready') }}"
            class="pass-shell relative grid grid-cols-1 lg:grid-cols-12 rounded-[28px] border border-outline shadow-[0_24px_60px_-34px_rgba(22,53,31,0.34)] overflow-hidden bg-surface {{ $errors->any() ? 'pass-error-shake' : '' }}"
        >
            <!-- Perforation notches (desktop vertical seam) -->
            <span class="hidden lg:block pointer-events-none absolute -top-3.5 left-[41.6667%] -translate-x-1/2 w-7 h-7 rounded-full bg-[#FBFAF6] border border-outline z-20" aria-hidden="true"></span>
            <span class="hidden lg:block pointer-events-none absolute -bottom-3.5 left-[41.6667%] -translate-x-1/2 w-7 h-7 rounded-full bg-[#FBFAF6] border border-outline z-20" aria-hidden="true"></span>

            <!-- Left Stub: Interactive Forest Recovery Slip (purely decorative mirror) -->
            <aside
                aria-hidden="true"
                class="relative lg:col-span-5 bg-primary text-[#FBFAF6] p-8 sm:p-10 flex flex-col justify-between gap-10 lg:border-r lg:border-dashed lg:border-white/20"
            >
                <!-- Top lanyard slot + status icon -->
                <div class="flex items-center justify-between gap-4">
                    <div class="w-12 h-2.5 rounded-full bg-[#FBFAF6]/20 ring-1 ring-inset ring-white/15"></div>

                    <span class="inline-flex items-center justify-center w-9 h-9 rounded-full transition-all duration-300 {{ $errors->any() ? 'bg-manual-surface text-manual-ink' : (session('status') ? 'bg-primary-container text-primary scale-105' : 'bg-white/10 text-primary-container') }}">
                        <span class="material-symbols-outlined text-lg">
                            @if ($errors->any())
                                error
                            @elseif (session('status'))
                                mark_email_read
                            @else
                                key
                            @endif
                        </span>
                    </span>
                </div>

                <!-- Stamp & Recovery State Copy -->
                <div class="space-y-6">
                    <div class="flex items-center gap-4">
                        <div
                            class="w-14 h-14 rounded-2xl flex items-center justify-center font-headline font-extrabold text-xl tracking-tight transition-all duration-300 shrink-0 {{ $errors->any() ? 'bg-manual-surface text-manual-ink' : 'bg-primary-container text-primary' }}"
                            :class="hasEmail ? 'rotate-0 scale-100' : '-rotate-3 scale-95'"
                        >
                            @if (session('status'))
                                <span class="material-symbols-outlined text-2xl">check</span>
                            @else
                                <span x-show="passInitials" x-text="passInitials" x-cloak></span>
                                <span x-show="!passInitials" class="material-symbols-outlined text-2xl">lock_reset</span>
                            @endif
                        </div>

                        <div class="min-w-0">
                            <p class="font-headline font-extrabold text-2xl leading-tight tracking-tight text-[#FBFAF6]">
                                @if (session('status'))
                                    Link dispatched.
                                @elseif ($errors->any())
                                    Hold on.
                                @else
                                    Need a spare key?
                                @endif
                            </p>
                            <p class="text-sm text-[#FBFAF6]/70 truncate" x-text="passHandle">Enter your email to prepare slip</p>
                        </div>
                    </div>

                    <!-- 3-step recovery progress strip -->
                    <div class="space-y-2.5 pt-2">
                        <div class="grid grid-cols-3 gap-2">
                            <span
                                class="h-2 rounded-full transition-all duration-300"
                                :class="hasEmail || {{ session('status') ? 'true' : 'false' }} ? 'bg-primary-container' : 'bg-white/15'"
                            ></span>
                            <span
                                class="h-2 rounded-full transition-all duration-300"
                                :class="looksLikeEmail || {{ session('status') ? 'true' : 'false' }} ? 'bg-primary-container' : 'bg-white/15'"
                            ></span>
                            <span
                                class="h-2 rounded-full transition-all duration-300 {{ session('status') ? 'bg-primary-container' : 'bg-white/15' }}"
                            ></span>
                        </div>

                        <p class="text-xs font-medium {{ $errors->any() ? 'text-manual-surface' : 'text-[#FBFAF6]/65' }}">
                            <span wire:loading.remove wire:target="sendPasswordResetLink">
                                @if (session('status'))
                                    Check your inbox and spam folder.
                                @elseif ($errors->any())
                                    Double-check the email format.
                                @else
                                    <span x-show="!hasEmail">We'll mail a fresh reset link.</span>
                                    <span x-show="hasEmail && !looksLikeEmail" x-cloak>Finish typing your email address.</span>
                                    <span x-show="looksLikeEmail" x-cloak>Ready to send your reset link.</span>
                                @endif
                            </span>
                            <span wire:loading wire:target="sendPasswordResetLink" class="text-primary-container">
                                Sending reset link…
                            </span>
                        </p>
                    </div>
                </div>

                <!-- Minimal Keycard Barcode Accent -->
                <div class="pt-6 border-t border-white/15 flex items-center justify-between gap-4">
                    <svg class="h-7 w-28 text-[#FBFAF6]/40" viewBox="0 0 112 28" fill="currentColor" focusable="false">
                        <rect x="0" y="0" width="2" height="28" rx="1" />
                        <rect x="5" y="0" width="4" height="28" rx="1" />
                        <rect x="12" y="0" width="1.5" height="28" rx="0.75" />
                        <rect x="17" y="0" width="3" height="28" rx="1" />
                        <rect x="23" y="0" width="2" height="28" rx="1" />
                        <rect x="28" y="0" width="1.5" height="28" rx="0.75" />
                        <rect x="33" y="0" width="5" height="28" rx="1" />
                        <rect x="41" y="0" width="2" height="28" rx="1" />
                        <rect x="46" y="0" width="3" height="28" rx="1" />
                        <rect x="53" y="0" width="1.5" height="28" rx="0.75" />
                        <rect x="58" y="0" width="4" height="28" rx="1" />
                        <rect x="65" y="0" width="2" height="28" rx="1" />
                        <rect x="70" y="0" width="3.5" height="28" rx="1" />
                        <rect x="77" y="0" width="1.5" height="28" rx="0.75" />
                        <rect x="82" y="0" width="4.5" height="28" rx="1" />
                        <rect x="90" y="0" width="2" height="28" rx="1" />
                        <rect x="95" y="0" width="3" height="28" rx="1" />
                        <rect x="102" y="0" width="1.5" height="28" rx="0.75" />
                        <rect x="107" y="0" width="5" height="28" rx="1" />
                    </svg>
                    <span class="font-headline font-bold text-sm tracking-tight text-primary-container">Reset pass</span>
                </div>
            </aside>

            <!-- Right Stub: Crisp Paper Form -->
            <section class="lg:col-span-7 bg-surface p-8 sm:p-10 lg:p-12 flex flex-col justify-center">
                <div class="w-full max-w-sm mx-auto">
                    <div class="space-y-2 mb-8">
                        <h1 class="font-headline font-extrabold text-3xl sm:text-4xl tracking-tight text-primary leading-tight">
                            Forgot password
                        </h1>
                        <p class="text-base text-on-surface-variant leading-relaxed">
                            Enter your registered email and we'll send you a reset link.
                        </p>
                    </div>

                    <!-- Success Status -->
                    @if (session('status'))
                        <div role="status" class="mb-6 flex items-start gap-2.5 rounded-2xl bg-success-container border border-success/20 px-4 py-3 text-sm font-medium text-on-success-container">
                            <span class="material-symbols-outlined text-lg text-success shrink-0 mt-0.5" aria-hidden="true">check_circle</span>
                            <span>{{ session('status') }}</span>
                        </div>
                    @endif

                    <!-- Form -->
                    <form wire:submit="sendPasswordResetLink" class="space-y-5" novalidate>
                        <div class="space-y-1.5">
                            <label for="email" class="block text-sm font-semibold text-on-surface">
                                Email
                            </label>
                            <input
                                wire:model="email"
                                id="email"
                                name="email"
                                type="email"
                                required
                                autofocus
                                autocomplete="email"
                                placeholder="you@yourgym.com"
                                @input="emailPreview = $event.target.value"
                                @error('email') aria-invalid="true" aria-describedby="email-error" @enderror
                                class="w-full bg-surface-container-lowest border rounded-2xl px-4 py-3 text-base text-on-surface placeholder:text-on-surface-variant/60 transition-colors focus:bg-surface focus:outline-none focus-visible:outline-none focus:ring-2 {{ $errors->has('email') ? 'border-error focus:border-error focus:ring-error/20' : 'border-outline hover:border-primary/40 focus:border-primary focus:ring-primary/15' }}"
                            />
                            @error('email')
                                <p id="email-error" role="alert" class="text-sm font-medium text-error pt-0.5">
                                    {{ $message }}
                                </p>
                            @enderror
                        </div>

                        <button
                            type="submit"
                            wire:loading.attr="disabled"
                            wire:target="sendPasswordResetLink"
                            class="group w-full flex items-center justify-center gap-2.5 bg-primary hover:bg-primary-dim text-white font-headline font-bold text-base py-3.5 px-6 rounded-full active:scale-[0.985] transition-all disabled:opacity-70 disabled:cursor-not-allowed cursor-pointer"
                        >
                            <span wire:loading.remove wire:target="sendPasswordResetLink" class="inline-flex items-center gap-2.5">
                                <span class="w-2 h-2 rounded-full bg-primary-container transition-transform duration-200 group-hover:scale-125" aria-hidden="true"></span>
                                <span>Send reset link</span>
                            </span>
                            <span wire:loading.inline-flex wire:target="sendPasswordResetLink" class="items-center gap-2">
                                <svg class="w-4 h-4 animate-spin text-primary-container" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                </svg>
                                <span>Sending…</span>
                            </span>
                        </button>
                    </form>

                    <!-- Secondary Navigation -->
                    <p class="mt-8 pt-6 border-t border-outline text-sm text-on-surface-variant text-center">
                        Remember your password?
                        <a href="{{ route('login') }}" wire:navigate class="font-semibold text-primary hover:underline underline-offset-4 ml-1">
                            Sign in
                        </a>
                    </p>
                </div>
            </section>
        </div>
    </main>

    <!-- Minimal Footer -->
    <footer class="w-full max-w-4xl mx-auto flex items-center justify-between gap-4 text-xs text-on-surface-variant">
        <p>© {{ date('Y') }} FluxFitness</p>
        <p>Press Enter to send</p>
    </footer>
</div>
