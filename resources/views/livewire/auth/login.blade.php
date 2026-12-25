<?php

use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Validate;
use Livewire\Volt\Component;

new #[Layout('components.layouts.blank', ['title' => 'Login | Fluxfitness | Gym Software | CRM, Billing, Member Tracking'])] class extends Component
{
    #[Validate('required|string|email')]
    public string $email = '';

    #[Validate('required|string')]
    public string $password = '';

    public bool $remember = false;

    /**
     * Handle an incoming authentication request.
     */
    public function login(): void
    {
        $this->validate();

        $this->ensureIsNotRateLimited();

        if (! Auth::attempt(['email' => $this->email, 'password' => $this->password], $this->remember)) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());
        Session::regenerate();

        $this->redirectIntended(default: route('profile', absolute: false));
    }

    /**
     * Ensure the authentication request is not rate limited.
     */
    protected function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout(request()));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => __('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the authentication rate limiting throttle key.
     */
    protected function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->email) . '|' . request()->ip());
    }
}; ?>

<div
    class="min-h-screen flex flex-col justify-between bg-[#FBFAF6] text-on-surface font-body antialiased px-4 py-6 sm:px-8 sm:py-8"
    x-data="{
        emailPreview: @js($email),
        pwCount: 0,
        showPassword: false,
        focusedField: 'email',
        get shiftGreeting() {
            const h = new Date().getHours();
            if (h < 12) return 'Morning shift.';
            if (h < 17) return 'Midday check-in.';
            if (h < 22) return 'Evening rush.';
            return 'Late closing.';
        },
        get passInitials() {
            const raw = (this.emailPreview || '').split('@')[0].trim();
            if (!raw) return '';
            const parts = raw.split(/[._\-+]+/).filter(Boolean);
            if (parts.length >= 2) return (parts[0][0] + parts[1][0]).toUpperCase();
            return raw.slice(0, 2).toUpperCase();
        },
        get passHandle() {
            const trimmed = (this.emailPreview || '').trim();
            if (!trimmed) return 'Enter your email to ready pass';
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
        #email:focus-visible,
        #password:focus-visible {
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

        <a href="{{ route('home') }}" wire:navigate class="inline-flex items-center gap-1.5 text-sm font-medium text-on-surface-variant hover:text-primary transition-colors">
            <span class="material-symbols-outlined text-lg" aria-hidden="true">arrow_back</span>
            <span>Back to site</span>
        </a>
    </header>

    <!-- Centerpiece: Perforated Front-Desk Access Pass -->
    <main class="w-full max-w-4xl mx-auto my-8 sm:my-12">
        <div
            wire:key="access-pass-{{ $errors->any() ? 'err-' . md5($errors->first()) : 'ok' }}"
            class="pass-shell relative grid grid-cols-1 lg:grid-cols-12 rounded-[28px] border border-outline shadow-[0_24px_60px_-34px_rgba(22,53,31,0.34)] overflow-hidden bg-surface {{ $errors->any() ? 'pass-error-shake' : '' }}"
        >
            <!-- Perforation notches (desktop vertical seam) -->
            <span class="hidden lg:block pointer-events-none absolute -top-3.5 left-[41.6667%] -translate-x-1/2 w-7 h-7 rounded-full bg-[#FBFAF6] border border-outline z-20" aria-hidden="true"></span>
            <span class="hidden lg:block pointer-events-none absolute -bottom-3.5 left-[41.6667%] -translate-x-1/2 w-7 h-7 rounded-full bg-[#FBFAF6] border border-outline z-20" aria-hidden="true"></span>

            <!-- Left Stub: Interactive Forest Access Pass (purely decorative mirror of form state) -->
            <aside
                aria-hidden="true"
                class="relative lg:col-span-5 bg-primary text-[#FBFAF6] p-8 sm:p-10 flex flex-col justify-between gap-10 lg:border-r lg:border-dashed lg:border-white/20"
            >
                <!-- Top lanyard slot + live lock glyph -->
                <div class="flex items-center justify-between gap-4">
                    <div class="w-12 h-2.5 rounded-full bg-[#FBFAF6]/20 ring-1 ring-inset ring-white/15"></div>

                    <span
                        class="inline-flex items-center justify-center w-9 h-9 rounded-full transition-all duration-300"
                        :class="focusedField === 'password' && showPassword ? 'bg-primary-container text-primary scale-105' : 'bg-white/10 text-primary-container'"
                    >
                        <span
                            class="material-symbols-outlined text-lg transition-transform duration-200"
                            x-text="showPassword ? 'lock_open' : 'lock'"
                        >lock</span>
                    </span>
                </div>

                <!-- Dynamic Avatar Stamp & Time-of-Day Greeting -->
                <div class="space-y-6">
                    <div class="flex items-center gap-4">
                        <div
                            class="w-14 h-14 rounded-2xl flex items-center justify-center font-headline font-extrabold text-xl tracking-tight transition-all duration-300 shrink-0 {{ $errors->any() ? 'bg-manual-surface text-manual-ink' : 'bg-primary-container text-primary' }}"
                            :class="passInitials ? 'rotate-0 scale-100' : '-rotate-3 scale-95'"
                        >
                            <span x-show="passInitials" x-text="passInitials" x-cloak></span>
                            <span x-show="!passInitials" class="material-symbols-outlined text-2xl">badge</span>
                        </div>

                        <div class="min-w-0">
                            <p class="font-headline font-extrabold text-2xl leading-tight tracking-tight text-[#FBFAF6]" x-text="shiftGreeting">Welcome in.</p>
                            <p class="text-sm text-[#FBFAF6]/70 truncate transition-colors" x-text="passHandle">Enter your email to ready pass</p>
                        </div>
                    </div>

                    <!-- Tactile PIN-dot strip reacting to password entry -->
                    <div class="space-y-2.5 pt-2">
                        <div class="flex items-center gap-2">
                            <template x-for="i in 8" :key="i">
                                <span
                                    class="h-2 flex-1 rounded-full transition-all duration-200"
                                    :class="i <= pwCount
                                        ? (focusedField === 'password' ? 'bg-primary-container scale-y-125' : 'bg-[#FBFAF6]/80')
                                        : 'bg-white/15'"
                                ></span>
                            </template>
                        </div>
                        <p class="text-xs font-medium transition-colors {{ $errors->any() ? 'text-manual-surface' : 'text-[#FBFAF6]/65' }}">
                            <span wire:loading.remove wire:target="login">
                                @if ($errors->any())
                                    Pass declined — check your details.
                                @else
                                    <span x-show="focusedField === 'email' && !passInitials">Tap in with your gym account.</span>
                                    <span x-show="focusedField === 'email' && passInitials" x-cloak>Pass matched. Enter your password.</span>
                                    <span x-show="focusedField === 'password' && pwCount === 0" x-cloak>Waiting for your passcode.</span>
                                    <span x-show="focusedField === 'password' && pwCount > 0" x-cloak>Passcode entered. Ready to unlock.</span>
                                @endif
                            </span>
                            <span wire:loading wire:target="login" class="text-primary-container">
                                Checking credentials…
                            </span>
                        </p>
                    </div>
                </div>

                <!-- Minimal Keycard Barcode Accent (drawn SVG, not fake telemetry) -->
                <div class="pt-6 border-t border-white/15 flex items-center justify-between gap-4">
                    <svg class="h-7 w-28 text-[#FBFAF6]/40" viewBox="0 0 112 28" fill="currentColor" focusable="false">
                        <rect x="0" y="0" width="3" height="28" rx="1" />
                        <rect x="6" y="0" width="1.5" height="28" rx="0.75" />
                        <rect x="11" y="0" width="4" height="28" rx="1" />
                        <rect x="19" y="0" width="2" height="28" rx="1" />
                        <rect x="24" y="0" width="1.5" height="28" rx="0.75" />
                        <rect x="29" y="0" width="5" height="28" rx="1" />
                        <rect x="38" y="0" width="2" height="28" rx="1" />
                        <rect x="43" y="0" width="3" height="28" rx="1" />
                        <rect x="50" y="0" width="1.5" height="28" rx="0.75" />
                        <rect x="55" y="0" width="4.5" height="28" rx="1" />
                        <rect x="63" y="0" width="2" height="28" rx="1" />
                        <rect x="69" y="0" width="3" height="28" rx="1" />
                        <rect x="75" y="0" width="1.5" height="28" rx="0.75" />
                        <rect x="80" y="0" width="5" height="28" rx="1" />
                        <rect x="89" y="0" width="2" height="28" rx="1" />
                        <rect x="94" y="0" width="3.5" height="28" rx="1" />
                        <rect x="101" y="0" width="1.5" height="28" rx="0.75" />
                        <rect x="106" y="0" width="6" height="28" rx="1" />
                    </svg>
                    <span class="font-headline font-bold text-sm tracking-tight text-primary-container">Door pass</span>
                </div>
            </aside>

            <!-- Right Stub: Crisp Paper Sign-In Form -->
            <section class="lg:col-span-7 bg-surface p-8 sm:p-10 lg:p-12 flex flex-col justify-center">
                <div class="w-full max-w-sm mx-auto">
                    <div class="space-y-2 mb-8">
                        <h1 class="font-headline font-extrabold text-3xl sm:text-4xl tracking-tight text-primary leading-tight">
                            Sign in
                        </h1>
                        <p class="text-base text-on-surface-variant leading-relaxed">
                            Unlock your gym dashboard, staff panel, or member pass.
                        </p>
                    </div>

                    <!-- Session Status -->
                    @if (session('status'))
                        <div role="status" class="mb-6 flex items-start gap-2.5 rounded-2xl bg-success-container border border-success/20 px-4 py-3 text-sm font-medium text-on-success-container">
                            <span class="material-symbols-outlined text-lg text-success shrink-0 mt-0.5" aria-hidden="true">check_circle</span>
                            <span>{{ session('status') }}</span>
                        </div>
                    @endif

                    <!-- Form -->
                    <form wire:submit="login" class="space-y-5" novalidate>
                        <!-- Email -->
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
                                @focus="focusedField = 'email'"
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

                        <!-- Password -->
                        <div class="space-y-1.5">
                            <div class="flex items-center justify-between gap-2">
                                <label for="password" class="block text-sm font-semibold text-on-surface">
                                    Password
                                </label>
                                @if (Route::has('password.request'))
                                    <a href="{{ route('password.request') }}" wire:navigate class="text-sm font-semibold text-primary hover:underline underline-offset-4">
                                        Forgot password?
                                    </a>
                                @endif
                            </div>
                            <div class="relative">
                                <input
                                    wire:model="password"
                                    id="password"
                                    name="password"
                                    x-bind:type="showPassword ? 'text' : 'password'"
                                    type="password"
                                    required
                                    autocomplete="current-password"
                                    placeholder="Enter your password"
                                    @focus="focusedField = 'password'"
                                    @input="pwCount = Math.min($event.target.value.length, 8)"
                                    @error('password') aria-invalid="true" aria-describedby="password-error" @enderror
                                    class="w-full bg-surface-container-lowest border rounded-2xl pl-4 pr-12 py-3 text-base text-on-surface placeholder:text-on-surface-variant/60 transition-colors focus:bg-surface focus:outline-none focus-visible:outline-none focus:ring-2 {{ $errors->has('password') ? 'border-error focus:border-error focus:ring-error/20' : 'border-outline hover:border-primary/40 focus:border-primary focus:ring-primary/15' }}"
                                />
                                <button
                                    type="button"
                                    @click="showPassword = !showPassword"
                                    :aria-label="showPassword ? 'Hide password' : 'Show password'"
                                    :aria-pressed="showPassword.toString()"
                                    aria-label="Show password"
                                    class="absolute right-1.5 top-1/2 -translate-y-1/2 w-9 h-9 inline-flex items-center justify-center rounded-xl text-on-surface-variant hover:text-primary hover:bg-surface-container transition-colors cursor-pointer"
                                >
                                    <span class="material-symbols-outlined text-xl" x-text="showPassword ? 'visibility_off' : 'visibility'" aria-hidden="true">visibility</span>
                                </button>
                            </div>
                            @error('password')
                                <p id="password-error" role="alert" class="text-sm font-medium text-error pt-0.5">
                                    {{ $message }}
                                </p>
                            @enderror
                        </div>

                        <!-- Remember Me -->
                        <div class="pt-0.5">
                            <label for="remember" class="inline-flex items-center gap-2.5 cursor-pointer group select-none">
                                <span class="relative inline-flex items-center justify-center">
                                    <input
                                        id="remember"
                                        type="checkbox"
                                        wire:model="remember"
                                        class="peer appearance-none w-4 h-4 rounded border border-on-surface-variant/45 bg-surface checked:bg-primary checked:border-primary hover:border-primary transition-colors cursor-pointer focus-visible:outline-2 focus-visible:outline-primary focus-visible:outline-offset-2"
                                    />
                                    <span class="material-symbols-outlined absolute text-xs text-primary-container font-bold opacity-0 peer-checked:opacity-100 pointer-events-none transition-opacity" aria-hidden="true">check</span>
                                </span>
                                <span class="text-sm font-medium text-on-surface-variant group-hover:text-on-surface transition-colors">
                                    Keep me signed in
                                </span>
                            </label>
                        </div>

                        <!-- Submit Button -->
                        <button
                            type="submit"
                            wire:loading.attr="disabled"
                            wire:target="login"
                            class="group w-full flex items-center justify-center gap-2.5 bg-primary hover:bg-primary-dim text-white font-headline font-bold text-base py-3.5 px-6 rounded-full active:scale-[0.985] transition-all disabled:opacity-70 disabled:cursor-not-allowed cursor-pointer"
                        >
                            <span wire:loading.remove wire:target="login" class="inline-flex items-center gap-2.5">
                                <span class="w-2 h-2 rounded-full bg-primary-container transition-transform duration-200 group-hover:scale-125" aria-hidden="true"></span>
                                <span>Sign in</span>
                            </span>
                            <span wire:loading.inline-flex wire:target="login" class="items-center gap-2">
                                <svg class="w-4 h-4 animate-spin text-primary-container" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                </svg>
                                <span>Signing in…</span>
                            </span>
                        </button>
                    </form>

                    <!-- Secondary Navigation -->
                    @if (Route::has('register'))
                        <p class="mt-8 pt-6 border-t border-outline text-sm text-on-surface-variant text-center">
                            Don't have an account?
                            <a href="{{ route('register') }}" wire:navigate class="font-semibold text-primary hover:underline underline-offset-4 ml-1">
                                Sign up
                            </a>
                        </p>
                    @elseif (Route::has('request-demo'))
                        <p class="mt-8 pt-6 border-t border-outline text-sm text-on-surface-variant text-center">
                            New to FluxFitness?
                            <a href="{{ route('request-demo') }}" wire:navigate class="font-semibold text-primary hover:underline underline-offset-4 ml-1">
                                Book a demo
                            </a>
                        </p>
                    @endif
                </div>
            </section>
        </div>
    </main>

    <!-- Minimal Footer -->
    <footer class="w-full max-w-4xl mx-auto flex items-center justify-between gap-4 text-xs text-on-surface-variant">
        <p>© {{ date('Y') }} FluxFitness</p>
        <p>Press Enter to sign in</p>
    </footer>
</div>
