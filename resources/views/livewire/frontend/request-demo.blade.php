<div>
    <!-- Toast Messages -->
    @livewire('toast')

    {{-- 1 · Hero & Demo Booking Form --}}
    <section class="relative pt-24 pb-16 sm:pt-32 sm:pb-24 bg-lime-wash dot-grid border-b border-outline">
        <div class="container mx-auto px-4 sm:px-6 max-w-7xl relative z-10">
            <!-- Breadcrumb -->
            <nav aria-label="Breadcrumb" class="flex items-center gap-2 text-xs font-medium text-on-surface-variant mb-8 sm:mb-10">
                <a href="{{ route('home') }}" wire:navigate class="hover:text-primary transition-colors inline-flex items-center gap-1 min-h-[28px]">
                    <span class="material-symbols-outlined text-sm" aria-hidden="true">home</span>
                    <span>Home</span>
                </a>
                <span class="text-on-surface-variant/50" aria-hidden="true">/</span>
                <span class="text-primary font-semibold" aria-current="page">Request Demo</span>
            </nav>

            <div class="grid lg:grid-cols-12 gap-10 lg:gap-14 items-start">
                <!-- Left Column: Headline & Walkthrough Agenda -->
                <div class="lg:col-span-6 space-y-8 lg:pr-4">
                    <div class="space-y-4">
                        <h1 class="font-headline font-extrabold text-4xl sm:text-5xl lg:text-6xl text-on-surface tracking-[-0.04em] leading-[0.98] text-balance">
                            See how FluxFitness runs your gym.
                        </h1>

                        <p class="text-on-surface-variant text-base sm:text-lg leading-relaxed max-w-[54ch]">
                            Book a 20-minute 1-on-1 walkthrough. We show you automated WhatsApp fee reminders, biometric turnstile gates, and GST billing configured for your setup.
                        </p>
                    </div>

                    <!-- Ruled Walkthrough Agenda -->
                    <ul class="divide-y divide-outline border-t border-b border-outline">
                        <li class="py-4 flex items-start gap-4">
                            <span class="material-symbols-outlined text-xl text-primary flex-shrink-0 mt-0.5" aria-hidden="true">mark_chat_read</span>
                            <div class="space-y-0.5">
                                <h2 class="font-headline font-bold text-on-surface text-base leading-snug">Automated WhatsApp fee reminders</h2>
                                <p class="text-on-surface-variant text-sm leading-relaxed">
                                    Scheduled T-7, T-3, and T-1 expiry alerts with a Razorpay UPI link and instant GST receipt on payment.
                                </p>
                            </div>
                        </li>

                        <li class="py-4 flex items-start gap-4">
                            <span class="material-symbols-outlined text-xl text-primary flex-shrink-0 mt-0.5" aria-hidden="true">fingerprint</span>
                            <div class="space-y-0.5">
                                <h2 class="font-headline font-bold text-on-surface text-base leading-snug">Biometric &amp; rotating QR gate sync</h2>
                                <p class="text-on-surface-variant text-sm leading-relaxed">
                                    Works with eSSL, ZKTeco, Realtime, and Hikvision terminals. Active memberships open the gate; expired passes are held automatically.
                                </p>
                            </div>
                        </li>

                        <li class="py-4 flex items-start gap-4">
                            <span class="material-symbols-outlined text-xl text-primary flex-shrink-0 mt-0.5" aria-hidden="true">shield_person</span>
                            <div class="space-y-0.5">
                                <h2 class="font-headline font-bold text-on-surface text-base leading-snug">Owner visibility &amp; staff privacy</h2>
                                <p class="text-on-surface-variant text-sm leading-relaxed">
                                    Track collections, attendance, and branch performance while masking member phone numbers from trainers and desk staff.
                                </p>
                            </div>
                        </li>

                        <li class="py-4 flex items-start gap-4">
                            <span class="material-symbols-outlined text-xl text-primary flex-shrink-0 mt-0.5" aria-hidden="true">upload_file</span>
                            <div class="space-y-0.5">
                                <h2 class="font-headline font-bold text-on-surface text-base leading-snug">Excel &amp; CSV member migration</h2>
                                <p class="text-on-surface-variant text-sm leading-relaxed">
                                    Import directly with the built-in tool or share your existing sheet so we can map active members and validity dates with you.
                                </p>
                            </div>
                        </li>
                    </ul>

                    <!-- Direct Contact Strip -->
                    <div class="flex flex-wrap items-center justify-between gap-4 text-sm">
                        <div class="flex flex-wrap items-center gap-x-5 gap-y-2 text-xs font-semibold text-primary">
                            <span class="inline-flex items-center gap-1.5">
                                <span class="material-symbols-outlined text-base" aria-hidden="true">check_circle</span>
                                No credit card
                            </span>
                            <span class="inline-flex items-center gap-1.5">
                                <span class="material-symbols-outlined text-base" aria-hidden="true">check_circle</span>
                                Works on phone or PC
                            </span>
                        </div>

                        @if(config('app.contact_phone'))
                            <div class="flex flex-wrap items-center gap-3 text-xs font-semibold">
                                <a href="{{ $this->whatsAppUrl }}"
                                   target="_blank"
                                   rel="noopener"
                                   class="inline-flex items-center gap-1.5 min-h-[40px] px-4 rounded-full bg-white border border-outline text-primary hover:border-primary active:scale-[0.98] transition-all">
                                    <span class="material-symbols-outlined text-base" aria-hidden="true">chat</span>
                                    <span>WhatsApp</span>
                                </a>
                                <a href="tel:{{ config('app.contact_phone') }}"
                                   class="inline-flex items-center gap-1.5 min-h-[40px] px-2 text-primary hover:underline underline-offset-4">
                                    <span class="material-symbols-outlined text-base" aria-hidden="true">call</span>
                                    <span class="tabular-nums">{{ config('app.contact_phone') }}</span>
                                </a>
                            </div>
                        @endif
                    </div>
                </div>

                <!-- Right Column: Sticky Demo Booking Form -->
                <div class="lg:col-span-6 lg:sticky lg:top-24">
                    <div class="paper-card p-6 sm:p-8 lg:p-9 space-y-6">
                        @if(! $isSubmitted)
                            <div class="space-y-1.5 border-b border-outline pb-5">
                                <h2 class="font-headline font-extrabold text-2xl sm:text-3xl tracking-[-0.02em] text-on-surface">
                                    Book your free demo
                                </h2>
                                <p class="text-sm text-on-surface-variant">
                                    Share your details and our team will reach out to schedule a convenient walkthrough time.
                                </p>
                            </div>

                            <form wire:submit.prevent="submitRequest" wire:loading.attr="aria-busy" wire:target="submitRequest" class="space-y-4 text-sm" novalidate>
                                <!-- Offline Banner -->
                                <div wire:offline role="status" aria-live="polite" class="p-3.5 rounded-2xl bg-warning-container border border-warning/30 text-on-warning-container text-xs font-medium flex items-center gap-2.5">
                                    <span class="material-symbols-outlined text-lg flex-shrink-0" aria-hidden="true">wifi_off</span>
                                    <span>You appear to be offline. Check your connection before submitting.</span>
                                </div>

                                <!-- Rate Limit Error Banner -->
                                @error('rate_limit')
                                    <div role="alert" class="p-3.5 rounded-2xl bg-error-container border border-manual-border text-error text-xs font-medium flex items-start gap-2.5 break-words">
                                        <span class="material-symbols-outlined text-lg flex-shrink-0" aria-hidden="true">timer</span>
                                        <span>{{ $message }}</span>
                                    </div>
                                @enderror

                                <!-- Multi-Field Validation Error Summary -->
                                @php
                                    $fieldErrors = collect($errors->getMessages())->except('rate_limit');
                                @endphp
                                @if($fieldErrors->count() > 1)
                                    <div role="alert" class="p-4 rounded-2xl bg-error-container border border-manual-border text-on-error-container text-xs space-y-2">
                                        <p class="font-bold flex items-center gap-1.5">
                                            <span class="material-symbols-outlined text-base flex-shrink-0" aria-hidden="true">error</span>
                                            <span>Please fix {{ $fieldErrors->count() }} fields before submitting:</span>
                                        </p>
                                        <ul class="list-disc pl-5 space-y-1">
                                            @foreach($fieldErrors as $field => $messages)
                                                <li>
                                                    <a href="#{{ $field }}" class="underline underline-offset-2 font-medium break-words">
                                                        {{ $messages[0] }}
                                                    </a>
                                                </li>
                                            @endforeach
                                        </ul>
                                    </div>
                                @endif

                                <!-- Full Name -->
                                <div class="space-y-1.5 min-w-0">
                                    <label for="name" class="block text-xs font-bold uppercase tracking-[0.08em] text-on-surface">
                                        Full Name <span class="text-error" aria-hidden="true">*</span>
                                    </label>
                                    <div class="relative">
                                        <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-on-surface-variant">
                                            <span class="material-symbols-outlined text-lg" aria-hidden="true">person</span>
                                        </div>
                                        <input
                                            type="text"
                                            id="name"
                                            wire:model="name"
                                            autocomplete="name"
                                            maxlength="255"
                                            aria-invalid="{{ $errors->has('name') ? 'true' : 'false' }}"
                                            @error('name') aria-describedby="name-error" @enderror
                                            class="w-full min-h-[46px] pl-11 pr-4 py-3 border rounded-2xl text-on-surface placeholder:text-on-surface-variant outline-none focus:!outline-none focus-visible:!outline-none transition-colors text-base sm:text-sm {{ $errors->has('name') ? 'bg-manual-surface/40 border-error focus:border-error focus:ring-2 focus:ring-error/15' : 'bg-surface-container-low border-outline focus:bg-white focus:border-primary focus:ring-2 focus:ring-primary/15' }}"
                                            placeholder="e.g. Rahul Sharma"
                                            required
                                        >
                                    </div>
                                    @error('name')
                                        <p id="name-error" role="alert" class="text-xs font-medium text-error leading-snug break-words">{{ $message }}</p>
                                    @enderror
                                </div>

                                <!-- Email & Phone Row -->
                                <div class="grid sm:grid-cols-2 gap-4">
                                    <div class="space-y-1.5 min-w-0">
                                        <label for="email" class="block text-xs font-bold uppercase tracking-[0.08em] text-on-surface">
                                            Email Address <span class="text-error" aria-hidden="true">*</span>
                                        </label>
                                        <div class="relative">
                                            <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-on-surface-variant">
                                                <span class="material-symbols-outlined text-lg" aria-hidden="true">mail</span>
                                            </div>
                                            <input
                                                type="email"
                                                id="email"
                                                wire:model="email"
                                                autocomplete="email"
                                                inputmode="email"
                                                autocapitalize="none"
                                                spellcheck="false"
                                                maxlength="255"
                                                aria-invalid="{{ $errors->has('email') ? 'true' : 'false' }}"
                                                @error('email') aria-describedby="email-error" @enderror
                                                class="w-full min-h-[46px] pl-11 pr-4 py-3 border rounded-2xl text-on-surface placeholder:text-on-surface-variant outline-none focus:!outline-none focus-visible:!outline-none transition-colors text-base sm:text-sm {{ $errors->has('email') ? 'bg-manual-surface/40 border-error focus:border-error focus:ring-2 focus:ring-error/15' : 'bg-surface-container-low border-outline focus:bg-white focus:border-primary focus:ring-2 focus:ring-primary/15' }}"
                                                placeholder="rahul@fitzone.com"
                                                required
                                            >
                                        </div>
                                        @error('email')
                                            <p id="email-error" role="alert" class="text-xs font-medium text-error leading-snug break-words">{{ $message }}</p>
                                        @enderror
                                    </div>

                                    <div class="space-y-1.5 min-w-0">
                                        <label for="phone" class="block text-xs font-bold uppercase tracking-[0.08em] text-on-surface">
                                            Phone / WhatsApp <span class="text-error" aria-hidden="true">*</span>
                                        </label>
                                        <div class="relative">
                                            <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-on-surface-variant">
                                                <span class="material-symbols-outlined text-lg" aria-hidden="true">phone_iphone</span>
                                            </div>
                                            <input
                                                type="tel"
                                                id="phone"
                                                wire:model="phone"
                                                autocomplete="tel"
                                                inputmode="tel"
                                                autocapitalize="none"
                                                maxlength="30"
                                                aria-invalid="{{ $errors->has('phone') ? 'true' : 'false' }}"
                                                @error('phone') aria-describedby="phone-error" @enderror
                                                class="w-full min-h-[46px] pl-11 pr-4 py-3 border rounded-2xl text-on-surface placeholder:text-on-surface-variant outline-none focus:!outline-none focus-visible:!outline-none transition-colors text-base sm:text-sm tabular-nums {{ $errors->has('phone') ? 'bg-manual-surface/40 border-error focus:border-error focus:ring-2 focus:ring-error/15' : 'bg-surface-container-low border-outline focus:bg-white focus:border-primary focus:ring-2 focus:ring-primary/15' }}"
                                                placeholder="+91 98200 00000"
                                                required
                                            >
                                        </div>
                                        @error('phone')
                                            <p id="phone-error" role="alert" class="text-xs font-medium text-error leading-snug break-words">{{ $message }}</p>
                                        @enderror
                                    </div>
                                </div>

                                <!-- Gym Name & Members Row -->
                                <div class="grid sm:grid-cols-2 gap-4">
                                    <div class="space-y-1.5 min-w-0">
                                        <label for="company_name" class="block text-xs font-bold uppercase tracking-[0.08em] text-on-surface">
                                            Gym Name <span class="font-normal normal-case tracking-normal text-on-surface-variant">(optional)</span>
                                        </label>
                                        <div class="relative">
                                            <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-on-surface-variant">
                                                <span class="material-symbols-outlined text-lg" aria-hidden="true">fitness_center</span>
                                            </div>
                                            <input
                                                type="text"
                                                id="company_name"
                                                wire:model="company_name"
                                                autocomplete="organization"
                                                maxlength="255"
                                                aria-invalid="{{ $errors->has('company_name') ? 'true' : 'false' }}"
                                                @error('company_name') aria-describedby="company_name-error" @enderror
                                                class="w-full min-h-[46px] pl-11 pr-4 py-3 border rounded-2xl text-on-surface placeholder:text-on-surface-variant outline-none focus:!outline-none focus-visible:!outline-none transition-colors text-base sm:text-sm {{ $errors->has('company_name') ? 'bg-manual-surface/40 border-error focus:border-error focus:ring-2 focus:ring-error/15' : 'bg-surface-container-low border-outline focus:bg-white focus:border-primary focus:ring-2 focus:ring-primary/15' }}"
                                                placeholder="e.g. Iron Paradise Gym"
                                            >
                                        </div>
                                        @error('company_name')
                                            <p id="company_name-error" role="alert" class="text-xs font-medium text-error leading-snug break-words">{{ $message }}</p>
                                        @enderror
                                    </div>

                                    <div class="space-y-1.5 min-w-0">
                                        <label for="gym_size" class="block text-xs font-bold uppercase tracking-[0.08em] text-on-surface">
                                            Member Count <span class="font-normal normal-case tracking-normal text-on-surface-variant">(optional)</span>
                                        </label>
                                        <div class="relative">
                                            <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-on-surface-variant">
                                                <span class="material-symbols-outlined text-lg" aria-hidden="true">group</span>
                                            </div>
                                            <input
                                                type="number"
                                                id="gym_size"
                                                wire:model="gym_size"
                                                min="1"
                                                max="100000"
                                                step="1"
                                                inputmode="numeric"
                                                aria-invalid="{{ $errors->has('gym_size') ? 'true' : 'false' }}"
                                                @error('gym_size') aria-describedby="gym_size-error" @enderror
                                                class="w-full min-h-[46px] pl-11 pr-4 py-3 border rounded-2xl text-on-surface placeholder:text-on-surface-variant outline-none focus:!outline-none focus-visible:!outline-none transition-colors text-base sm:text-sm tabular-nums {{ $errors->has('gym_size') ? 'bg-manual-surface/40 border-error focus:border-error focus:ring-2 focus:ring-error/15' : 'bg-surface-container-low border-outline focus:bg-white focus:border-primary focus:ring-2 focus:ring-primary/15' }}"
                                                placeholder="e.g. 250"
                                            >
                                        </div>
                                        @error('gym_size')
                                            <p id="gym_size-error" role="alert" class="text-xs font-medium text-error leading-snug break-words">{{ $message }}</p>
                                        @enderror
                                    </div>
                                </div>

                                <!-- Specific Questions or Challenges -->
                                <div class="space-y-1.5 min-w-0" x-data="{ msgLen: {{ mb_strlen($message) }} }">
                                    <div class="flex items-baseline justify-between gap-2">
                                        <label for="message" class="block text-xs font-bold uppercase tracking-[0.08em] text-on-surface">
                                            Questions or Setup Notes <span class="font-normal normal-case tracking-normal text-on-surface-variant">(optional)</span>
                                        </label>
                                        <span x-show="msgLen >= 800" x-cloak class="text-xs tabular-nums flex-shrink-0" :class="msgLen >= 1000 ? 'text-error font-semibold' : 'text-on-surface-variant'" x-text="`${msgLen}/1000`"></span>
                                    </div>
                                    <textarea
                                        id="message"
                                        wire:model="message"
                                        @input="msgLen = $event.target.value.length"
                                        rows="3"
                                        maxlength="1000"
                                        aria-invalid="{{ $errors->has('message') ? 'true' : 'false' }}"
                                        @error('message') aria-describedby="message-error" @enderror
                                        class="w-full min-h-[104px] max-h-[280px] px-4 py-3 border rounded-2xl text-on-surface placeholder:text-on-surface-variant outline-none focus:!outline-none focus-visible:!outline-none transition-colors text-base sm:text-sm resize-y {{ $errors->has('message') ? 'bg-manual-surface/40 border-error focus:border-error focus:ring-2 focus:ring-error/15' : 'bg-surface-container-low border-outline focus:bg-white focus:border-primary focus:ring-2 focus:ring-primary/15' }}"
                                        placeholder="e.g. Turnstile machine model, multi-branch setup, Excel import..."
                                    ></textarea>
                                    @error('message')
                                        <p id="message-error" role="alert" class="text-xs font-medium text-error leading-snug break-words">{{ $message }}</p>
                                    @enderror
                                </div>

                                <!-- Submit Button -->
                                <button
                                    type="submit"
                                    wire:loading.attr="disabled"
                                    wire:offline.attr="disabled"
                                    wire:target="submitRequest"
                                    class="w-full min-h-[52px] py-4 px-6 bg-primary-container hover:bg-primary-fixed-dim active:scale-[0.99] text-on-primary-container font-headline font-bold text-sm sm:text-base rounded-full transition-all uppercase tracking-wider cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed flex items-center justify-center gap-2"
                                >
                                    <span wire:loading.remove wire:target="submitRequest" class="inline-flex items-center gap-2">
                                        <span>Schedule Free Demo</span>
                                        <span class="material-symbols-outlined text-lg" aria-hidden="true">arrow_forward</span>
                                    </span>

                                    <span wire:loading.flex wire:target="submitRequest" class="items-center gap-2">
                                        <svg class="w-4 h-4 animate-spin text-on-primary-container" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                        </svg>
                                        <span>Submitting...</span>
                                    </span>
                                </button>

                                <!-- Privacy Footnote -->
                                <p class="pt-1 flex items-center gap-2 text-xs text-on-surface-variant">
                                    <span class="material-symbols-outlined text-primary text-base flex-shrink-0" aria-hidden="true">lock</span>
                                    <span>Your contact details are used only to coordinate your demo.</span>
                                </p>
                            </form>
                        @else
                            <!-- Success State -->
                            <div class="py-8 sm:py-10 text-center space-y-6">
                                <div class="w-16 h-16 rounded-full bg-primary-container text-on-primary-container border border-primary flex items-center justify-center mx-auto">
                                    <span class="material-symbols-outlined text-3xl" aria-hidden="true">check</span>
                                </div>

                                <div class="space-y-2">
                                    <h2 class="font-headline font-extrabold text-2xl sm:text-3xl text-on-surface tracking-[-0.02em]">
                                        Demo Request Received!
                                    </h2>
                                    <p class="text-sm text-on-surface-variant max-w-sm mx-auto leading-relaxed">
                                        Thank you! Our team will reach out shortly via phone or WhatsApp to confirm your walkthrough time.
                                    </p>
                                </div>

                                <ul class="text-left border-t border-b border-outline divide-y divide-outline text-xs sm:text-sm text-on-surface max-w-sm mx-auto">
                                    <li class="py-2.5 flex items-center gap-2.5">
                                        <span class="material-symbols-outlined text-primary text-base flex-shrink-0" aria-hidden="true">check</span>
                                        <span>We message you to confirm a walkthrough time.</span>
                                    </li>
                                    <li class="py-2.5 flex items-center gap-2.5">
                                        <span class="material-symbols-outlined text-primary text-base flex-shrink-0" aria-hidden="true">check</span>
                                        <span>Live demo tailored to your gym and hardware setup.</span>
                                    </li>
                                    <li class="py-2.5 flex items-center gap-2.5">
                                        <span class="material-symbols-outlined text-primary text-base flex-shrink-0" aria-hidden="true">check</span>
                                        <span>Help mapping your existing Excel or CSV member sheet.</span>
                                    </li>
                                </ul>

                                <div class="flex flex-col sm:flex-row items-center justify-center gap-3 pt-1">
                                    @if(config('app.contact_phone'))
                                        <a
                                            href="{{ $this->whatsAppUrl }}"
                                            target="_blank"
                                            rel="noopener"
                                            class="w-full sm:w-auto inline-flex items-center justify-center gap-2 min-h-[44px] px-5 py-2.5 rounded-full bg-primary-container hover:bg-primary-fixed-dim text-on-primary-container text-xs font-headline font-bold uppercase tracking-wider transition-colors"
                                        >
                                            <span class="material-symbols-outlined text-base" aria-hidden="true">chat</span>
                                            <span>Message on WhatsApp</span>
                                        </a>
                                    @endif

                                    <button
                                        type="button"
                                        wire:click="resetForm"
                                        wire:loading.attr="disabled"
                                        wire:target="resetForm"
                                        class="w-full sm:w-auto inline-flex items-center justify-center gap-2 min-h-[44px] px-5 py-2.5 rounded-full bg-white border border-outline text-primary text-xs font-headline font-bold uppercase tracking-wider hover:border-primary transition-colors cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed"
                                    >
                                        <span wire:loading.remove wire:target="resetForm">
                                            Submit Another Request
                                        </span>

                                        <span wire:loading.flex wire:target="resetForm" class="items-center gap-2">
                                            <svg class="w-3.5 h-3.5 animate-spin text-primary" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                            </svg>
                                            <span>Loading...</span>
                                        </span>
                                    </button>
                                </div>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- 2 · Manual vs FluxFitness Comparison --}}
    <section class="py-16 sm:py-24 bg-white border-b border-outline">
        <div class="container mx-auto px-4 sm:px-6 max-w-7xl space-y-10">
            <div class="max-w-2xl space-y-3">
                <h2 class="font-headline font-extrabold text-3xl sm:text-5xl leading-[1.02] tracking-[-0.04em] text-on-surface text-balance">
                    Daily gym friction, handled in one place.
                </h2>
                <p class="text-on-surface-variant text-sm sm:text-base leading-relaxed">
                    Replace paper registers, awkward payment calls, and scattered spreadsheets with clear workflows your front desk can run every day.
                </p>
            </div>

            @php
                $comparisons = [
                    [
                        'icon' => 'payments',
                        'title' => 'Chasing expired memberships',
                        'manual' => 'Desk staff forgets to check registers, makes awkward phone calls, or members train on expired plans.',
                        'flux' => 'WhatsApp sends scheduled T-7, T-3, and T-1 renewal reminders with a UPI link and instant GST receipt.',
                    ],
                    [
                        'icon' => 'meeting_room',
                        'title' => 'Peak-hour gate check-ins',
                        'manual' => 'Reception crowds up during morning and evening rush; expired passes slip straight onto the floor.',
                        'flux' => 'Biometric terminals and rotating QR codes verify active status in real time and stop expired passes at the gate.',
                    ],
                    [
                        'icon' => 'lock_person',
                        'title' => 'Trainer & member data privacy',
                        'manual' => 'Contact numbers sit in open registers or personal phones where staff can copy your entire member list.',
                        'flux' => 'Member phone numbers are masked for trainers and desk staff, with bulk Excel exports restricted to owners.',
                    ],
                    [
                        'icon' => 'analytics',
                        'title' => 'Owner remote visibility',
                        'manual' => 'You wait for evening cash tallies or sit at the desk all day just to see collections and renewals.',
                        'flux' => 'View daily collections, branch comparisons, expenses, and renewal forecasts from one owner login anywhere.',
                    ],
                ];
            @endphp

            <div class="paper-card overflow-hidden">
                <!-- Desktop Header Row -->
                <div class="hidden md:grid md:grid-cols-12 bg-surface-container border-b border-outline text-xs font-bold uppercase tracking-[0.12em]">
                    <div class="md:col-span-4 px-7 py-4 text-on-surface-variant">Daily workflow</div>
                    <div class="md:col-span-4 px-7 py-4 text-manual-ink border-l border-outline flex items-center gap-1.5">
                        <span class="material-symbols-outlined text-base" aria-hidden="true">close</span>
                        <span>By hand</span>
                    </div>
                    <div class="md:col-span-4 px-7 py-4 text-primary border-l border-outline bg-lime-wash flex items-center gap-1.5">
                        <span class="material-symbols-outlined text-base" aria-hidden="true">check_circle</span>
                        <span>With FluxFitness</span>
                    </div>
                </div>

                <!-- Comparison Rows -->
                <div class="divide-y divide-outline">
                    @foreach($comparisons as $item)
                        <div class="grid md:grid-cols-12">
                            <div class="md:col-span-4 px-6 py-5 md:px-7 md:py-6 flex items-center gap-3.5">
                                <span class="material-symbols-outlined text-xl text-primary flex-shrink-0" aria-hidden="true">{{ $item['icon'] }}</span>
                                <h3 class="font-headline font-bold text-base sm:text-lg text-on-surface leading-snug">
                                    {{ $item['title'] }}
                                </h3>
                            </div>

                            <div class="md:col-span-4 px-6 pb-4 md:px-7 md:py-6 md:border-l border-outline bg-manual-surface/40 space-y-1">
                                <div class="md:hidden font-headline font-bold text-manual-ink flex items-center gap-1 text-xs uppercase tracking-wider pt-3">
                                    <span class="material-symbols-outlined text-sm" aria-hidden="true">close</span>
                                    <span>By hand</span>
                                </div>
                                <p class="text-manual-ink text-sm leading-relaxed">{{ $item['manual'] }}</p>
                            </div>

                            <div class="md:col-span-4 px-6 py-4 md:px-7 md:py-6 md:border-l border-outline bg-lime-wash/40 space-y-1">
                                <div class="md:hidden font-headline font-bold text-primary flex items-center gap-1 text-xs uppercase tracking-wider">
                                    <span class="material-symbols-outlined text-sm" aria-hidden="true">check_circle</span>
                                    <span>With FluxFitness</span>
                                </div>
                                <p class="text-on-surface text-sm font-medium leading-relaxed">{{ $item['flux'] }}</p>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </section>

    {{-- 3 · Transparent Renewal Arithmetic Calculator --}}
    <section class="py-16 sm:py-24 bg-background border-b border-outline" id="leakage-calculator">
        <div class="container mx-auto px-4 sm:px-6 max-w-7xl space-y-10"
             x-data="{
                members: 350,
                selectedPreset: 350,
                renewals: 5,
                fee: 1999,
                setPreset(v) {
                    this.selectedPreset = v;
                    this.members = v;
                },
                get safeFee() {
                    return Math.max(0, Number(this.fee) || 0);
                },
                get monthlyRecovery() {
                    return Math.round(this.renewals * this.safeFee);
                },
                get annualRecovery() {
                    return this.monthlyRecovery * 12;
                },
                get annualRenewals() {
                    return this.renewals * 12;
                },
                get baseShare() {
                    return ((this.renewals / Math.max(this.members, 1)) * 100).toFixed(1) + '%';
                },
                formatInr(val) {
                    const num = Number(val);
                    if (isNaN(num) || !isFinite(num)) {
                        return '₹0';
                    }
                    return '₹' + num.toLocaleString('en-IN');
                },
                scrollToForm() {
                    const el = document.getElementById('name');
                    if (el) {
                        el.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        setTimeout(() => el.focus({ preventScroll: true }), 350);
                    }
                }
             }">

            <div class="max-w-3xl space-y-3">
                <h2 class="font-headline font-extrabold text-3xl sm:text-5xl leading-[1.02] tracking-[-0.04em] text-on-surface text-balance">
                    What a few saved renewals are worth.
                </h2>
                <p class="text-on-surface-variant text-sm sm:text-base leading-relaxed">
                    Adjust your own numbers below. This is plain arithmetic — renewals saved each month multiplied by your average monthly fee — not a forecast or promise.
                </p>
            </div>

            <div class="paper-card p-6 sm:p-10">
                <div class="grid lg:grid-cols-12 gap-8 lg:gap-12 items-center">
                    <!-- Controls -->
                    <div class="lg:col-span-6 space-y-6">
                        <div class="space-y-2.5">
                            <div class="text-xs font-bold uppercase tracking-[0.12em] text-on-surface-variant">Gym size presets</div>
                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                                <button type="button" @click="setPreset(150)" :aria-pressed="String(selectedPreset === 150)" :class="selectedPreset === 150 ? 'bg-primary border-primary text-white' : 'bg-white border-outline text-on-surface-variant hover:border-primary/60 hover:text-on-surface'" class="min-h-[56px] p-2.5 rounded-2xl border text-xs font-semibold cursor-pointer text-center transition-colors">
                                    <span class="tabular-nums block font-headline font-bold text-sm">150</span>
                                    <span class="text-xs block opacity-80">Studio</span>
                                </button>
                                <button type="button" @click="setPreset(350)" :aria-pressed="String(selectedPreset === 350)" :class="selectedPreset === 350 ? 'bg-primary border-primary text-white' : 'bg-white border-outline text-on-surface-variant hover:border-primary/60 hover:text-on-surface'" class="min-h-[56px] p-2.5 rounded-2xl border text-xs font-semibold cursor-pointer text-center transition-colors">
                                    <span class="tabular-nums block font-headline font-bold text-sm">350</span>
                                    <span class="text-xs block opacity-80">Medium</span>
                                </button>
                                <button type="button" @click="setPreset(750)" :aria-pressed="String(selectedPreset === 750)" :class="selectedPreset === 750 ? 'bg-primary border-primary text-white' : 'bg-white border-outline text-on-surface-variant hover:border-primary/60 hover:text-on-surface'" class="min-h-[56px] p-2.5 rounded-2xl border text-xs font-semibold cursor-pointer text-center transition-colors">
                                    <span class="tabular-nums block font-headline font-bold text-sm">750</span>
                                    <span class="text-xs block opacity-80">Large</span>
                                </button>
                                <button type="button" @click="setPreset(1200)" :aria-pressed="String(selectedPreset === 1200)" :class="selectedPreset === 1200 ? 'bg-primary border-primary text-white' : 'bg-white border-outline text-on-surface-variant hover:border-primary/60 hover:text-on-surface'" class="min-h-[56px] p-2.5 rounded-2xl border text-xs font-semibold cursor-pointer text-center transition-colors">
                                    <span class="tabular-nums block font-headline font-bold text-sm">1200+</span>
                                    <span class="text-xs block opacity-80">Chain</span>
                                </button>
                            </div>
                        </div>

                        <div class="space-y-3 pt-2">
                            <div class="flex justify-between items-baseline text-sm font-semibold">
                                <label for="slider-members" class="text-on-surface-variant">Active members</label>
                                <span class="text-2xl font-headline font-bold text-primary tabular-nums" x-text="members + ' members'"></span>
                            </div>
                            <input
                                type="range"
                                id="slider-members"
                                min="50"
                                max="1500"
                                step="25"
                                x-model.number="members"
                                @input="selectedPreset = null"
                                class="w-full h-2 rounded-full bg-outline accent-primary cursor-pointer"
                            >
                            <div class="flex justify-between text-xs text-on-surface-variant tabular-nums">
                                <span>50</span>
                                <span>500</span>
                                <span>1500+</span>
                            </div>
                        </div>

                        <div class="grid sm:grid-cols-2 gap-6 pt-5 border-t border-outline items-end">
                            <div class="space-y-3">
                                <div class="flex justify-between items-baseline text-sm font-semibold">
                                    <label for="slider-renewals" class="text-on-surface-variant">Renewals saved / mo</label>
                                    <span class="text-2xl font-headline font-bold text-primary tabular-nums" x-text="renewals"></span>
                                </div>
                                <input
                                    type="range"
                                    id="slider-renewals"
                                    min="1"
                                    max="25"
                                    step="1"
                                    x-model.number="renewals"
                                    class="w-full h-2 rounded-full bg-outline accent-primary cursor-pointer"
                                >
                                <div class="flex justify-between text-xs text-on-surface-variant tabular-nums">
                                    <span>1</span>
                                    <span>12</span>
                                    <span>25</span>
                                </div>
                            </div>

                            <div class="space-y-1.5">
                                <label for="average-fee" class="block text-xs font-bold uppercase tracking-[0.08em] text-on-surface-variant">
                                    Average monthly fee
                                </label>
                                <div class="relative">
                                    <span class="absolute inset-y-0 left-0 pl-4 flex items-center text-on-surface-variant font-semibold text-sm pointer-events-none" aria-hidden="true">₹</span>
                                    <input
                                        id="average-fee"
                                        type="number"
                                        min="0"
                                        max="50000"
                                        step="100"
                                        inputmode="numeric"
                                        x-model.number="fee"
                                        class="w-full min-h-[46px] pl-9 pr-4 py-3 rounded-2xl bg-surface-container-low border border-outline focus:bg-white focus:border-primary focus:ring-2 focus:ring-primary/15 text-base sm:text-sm font-semibold text-on-surface outline-none focus:!outline-none focus-visible:!outline-none tabular-nums"
                                    >
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Results Panel (Flat Lime Wash — Forest Plate reserved for closing CTA) -->
                    <div class="lg:col-span-6 space-y-5">
                        <div class="rounded-[24px] bg-lime-wash border border-outline p-6 sm:p-8 space-y-5">
                            <div class="space-y-1.5">
                                <div class="text-xs font-bold uppercase tracking-[0.12em] text-primary">Recovered dues per month</div>
                                <div class="font-headline font-extrabold text-4xl sm:text-5xl text-primary tracking-[-0.03em] tabular-nums leading-none" x-text="formatInr(monthlyRecovery)"></div>
                            </div>

                            <dl class="divide-y divide-outline border-t border-outline text-sm">
                                <div class="py-3 flex items-center justify-between">
                                    <dt class="text-on-surface-variant">Over 12 months</dt>
                                    <dd class="font-headline font-bold text-on-surface text-base tabular-nums" x-text="formatInr(annualRecovery)"></dd>
                                </div>
                                <div class="py-3 flex items-center justify-between">
                                    <dt class="text-on-surface-variant">Renewals per year</dt>
                                    <dd class="font-headline font-bold text-on-surface text-base tabular-nums" x-text="annualRenewals.toLocaleString('en-IN')"></dd>
                                </div>
                                <div class="pt-3 flex items-center justify-between">
                                    <dt class="text-on-surface-variant">Share of active base</dt>
                                    <dd class="font-headline font-bold text-on-surface text-base tabular-nums" x-text="baseShare"></dd>
                                </div>
                            </dl>
                        </div>

                        <button
                            type="button"
                            @click="scrollToForm()"
                            class="w-full min-h-[48px] py-3.5 px-6 rounded-full bg-primary hover:bg-primary-dim text-white font-headline font-bold text-sm uppercase tracking-wider inline-flex items-center justify-center gap-2 transition-colors cursor-pointer"
                        >
                            <span>Book a walkthrough for your gym</span>
                            <span class="material-symbols-outlined text-base" aria-hidden="true">arrow_upward</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- 4 · Built for Your Gym Setup & Hardware Ecosystem --}}
    <section class="py-16 sm:py-24 bg-white border-b border-outline">
        <div class="container mx-auto px-4 sm:px-6 max-w-7xl space-y-14">
            <div class="max-w-2xl space-y-3">
                <h2 class="font-headline font-extrabold text-3xl sm:text-5xl leading-[1.02] tracking-[-0.04em] text-on-surface text-balance">
                    Built for your specific gym setup.
                </h2>
                <p class="text-on-surface-variant text-sm sm:text-base leading-relaxed">
                    Whether you run a strength gym, a boutique studio, or a multi-branch chain, we tailor the demo to match how your floor operates.
                </p>
            </div>

            <!-- Ruled 3-Column Editorial Layout (no card boxes) -->
            <div class="grid md:grid-cols-3 gap-10 lg:gap-12">
                <div class="border-t-2 border-primary pt-6 flex flex-col gap-5">
                    <div class="space-y-3">
                        <span class="material-symbols-outlined text-2xl text-primary" aria-hidden="true">fitness_center</span>
                        <h3 class="font-headline font-bold text-xl text-on-surface">Commercial &amp; strength gyms</h3>
                        <p class="text-sm text-on-surface-variant leading-relaxed">High-volume check-ins, monthly or quarterly plans, turnstile access control, and GST billing.</p>
                    </div>
                    <ul class="space-y-2.5 text-sm text-on-surface border-t border-outline pt-4 mt-auto">
                        <li class="flex items-center gap-2"><span class="material-symbols-outlined text-primary text-base flex-shrink-0" aria-hidden="true">check</span>Biometric &amp; turnstile sync</li>
                        <li class="flex items-center gap-2"><span class="material-symbols-outlined text-primary text-base flex-shrink-0" aria-hidden="true">check</span>Automated WhatsApp renewal links</li>
                        <li class="flex items-center gap-2"><span class="material-symbols-outlined text-primary text-base flex-shrink-0" aria-hidden="true">check</span>Split payments &amp; GST PDF invoices</li>
                    </ul>
                </div>

                <div class="border-t-2 border-primary pt-6 flex flex-col gap-5">
                    <div class="space-y-3">
                        <span class="material-symbols-outlined text-2xl text-primary" aria-hidden="true">self_improvement</span>
                        <h3 class="font-headline font-bold text-xl text-on-surface">Studios, yoga &amp; CrossFit</h3>
                        <p class="text-sm text-on-surface-variant leading-relaxed">Flexible plan tiers, freeze rules with auto-extended expiry, and scoped trainer access.</p>
                    </div>
                    <ul class="space-y-2.5 text-sm text-on-surface border-t border-outline pt-4 mt-auto">
                        <li class="flex items-center gap-2"><span class="material-symbols-outlined text-primary text-base flex-shrink-0" aria-hidden="true">check</span>Rotating QR check-ins</li>
                        <li class="flex items-center gap-2"><span class="material-symbols-outlined text-primary text-base flex-shrink-0" aria-hidden="true">check</span>Freeze caps &amp; automatic extensions</li>
                        <li class="flex items-center gap-2"><span class="material-symbols-outlined text-primary text-base flex-shrink-0" aria-hidden="true">check</span>Member progress &amp; health logs</li>
                    </ul>
                </div>

                <div class="border-t-2 border-primary pt-6 flex flex-col gap-5">
                    <div class="space-y-3">
                        <span class="material-symbols-outlined text-2xl text-primary" aria-hidden="true">domain</span>
                        <h3 class="font-headline font-bold text-xl text-on-surface">Multi-branch gym chains</h3>
                        <p class="text-sm text-on-surface-variant leading-relaxed">Central owner oversight with strict branch data isolation and cross-branch roaming passes.</p>
                    </div>
                    <ul class="space-y-2.5 text-sm text-on-surface border-t border-outline pt-4 mt-auto">
                        <li class="flex items-center gap-2"><span class="material-symbols-outlined text-primary text-base flex-shrink-0" aria-hidden="true">check</span>One login across all branches</li>
                        <li class="flex items-center gap-2"><span class="material-symbols-outlined text-primary text-base flex-shrink-0" aria-hidden="true">check</span>Side-by-side branch comparisons</li>
                        <li class="flex items-center gap-2"><span class="material-symbols-outlined text-primary text-base flex-shrink-0" aria-hidden="true">check</span>Role-based manager &amp; staff portals</li>
                    </ul>
                </div>
            </div>

            <!-- Hardware Compatibility Strip -->
            <div class="rounded-[24px] bg-surface-container border border-outline p-6 sm:p-8 flex flex-col lg:flex-row lg:items-center justify-between gap-6">
                <div class="space-y-1.5 max-w-sm">
                    <h3 class="font-headline font-bold text-xl text-on-surface">Works with hardware you own</h3>
                    <p class="text-sm text-on-surface-variant leading-relaxed">
                        Connect standard biometric and access terminals without proprietary lock-in.
                    </p>
                </div>

                <ul class="grid grid-cols-2 sm:grid-cols-4 gap-3 flex-1">
                    <li class="px-4 py-3.5 rounded-2xl bg-white border border-outline flex items-center gap-3">
                        <span class="material-symbols-outlined text-xl text-primary flex-shrink-0" aria-hidden="true">fingerprint</span>
                        <div class="min-w-0">
                            <div class="font-headline font-bold text-sm text-on-surface truncate">eSSL</div>
                            <div class="text-xs text-on-surface-variant truncate">Biometric &amp; Face</div>
                        </div>
                    </li>
                    <li class="px-4 py-3.5 rounded-2xl bg-white border border-outline flex items-center gap-3">
                        <span class="material-symbols-outlined text-xl text-primary flex-shrink-0" aria-hidden="true">face</span>
                        <div class="min-w-0">
                            <div class="font-headline font-bold text-sm text-on-surface truncate">ZKTeco</div>
                            <div class="text-xs text-on-surface-variant truncate">ADMS &amp; LAN Sync</div>
                        </div>
                    </li>
                    <li class="px-4 py-3.5 rounded-2xl bg-white border border-outline flex items-center gap-3">
                        <span class="material-symbols-outlined text-xl text-primary flex-shrink-0" aria-hidden="true">door_sliding</span>
                        <div class="min-w-0">
                            <div class="font-headline font-bold text-sm text-on-surface truncate">Hikvision</div>
                            <div class="text-xs text-on-surface-variant truncate">ISAPI &amp; Turnstiles</div>
                        </div>
                    </li>
                    <li class="px-4 py-3.5 rounded-2xl bg-white border border-outline flex items-center gap-3">
                        <span class="material-symbols-outlined text-xl text-primary flex-shrink-0" aria-hidden="true">qr_code_2</span>
                        <div class="min-w-0">
                            <div class="font-headline font-bold text-sm text-on-surface truncate">Rotating QR</div>
                            <div class="text-xs text-on-surface-variant truncate">Anti-proxy gate</div>
                        </div>
                    </li>
                </ul>
            </div>
        </div>
    </section>

    @php
        $testimonialsList = $testimonials ?? [];
        $topicList = array_map(fn ($t) => $t['topic'] ?? 'Story', $testimonialsList);
    @endphp

    @if(!empty($testimonialsList))
    {{-- 5 · Configured Operator Stories Carousel --}}
    <section
        class="py-16 sm:py-24 bg-lime-wash border-b border-outline"
        role="region"
        aria-roledescription="carousel"
        aria-label="Gym operator stories"
        x-data="{
            current: 0,
            total: {{ count($testimonialsList) }},
            isPaused: false,
            progress: 0,
            progressInterval: null,
            topics: {{ \Illuminate\Support\Js::from($topicList) }},
            init() {
                if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                    this.isPaused = true;
                }
                this.startTimer();
            },
            destroy() {
                this.stopTimer();
            },
            startTimer() {
                this.stopTimer();
                this.progress = 0;
                this.progressInterval = setInterval(() => {
                    if (!this.isPaused) {
                        this.progress += 2;
                        if (this.progress >= 100) {
                            this.progress = 0;
                            this.next();
                        }
                    }
                }, 100);
            },
            stopTimer() {
                if (this.progressInterval) clearInterval(this.progressInterval);
            },
            next() {
                this.current = (this.current + 1) % this.total;
                this.progress = 0;
            },
            prev() {
                this.current = (this.current - 1 + this.total) % this.total;
                this.progress = 0;
            },
            goTo(index) {
                this.current = index;
                this.progress = 0;
                this.startTimer();
            }
        }"
    >
        <div class="container mx-auto px-4 sm:px-6 max-w-7xl">
            <div class="flex flex-col md:flex-row md:items-end justify-between mb-8 gap-6">
                <div class="space-y-3 max-w-2xl">
                    <h2 class="font-headline font-extrabold text-3xl sm:text-5xl leading-[1.02] tracking-[-0.04em] text-on-surface text-balance">
                        How teams use FluxFitness on the floor.
                    </h2>
                    <p class="text-on-surface-variant text-sm sm:text-base">
                        Examples across commercial strength gyms, boutique studios, and multi-branch setups.
                    </p>
                </div>

                <div class="flex items-center gap-2 self-start md:self-end">
                    <button
                        type="button"
                        @click="isPaused = !isPaused; if (!isPaused) startTimer();"
                        class="px-3.5 h-10 rounded-full bg-white border border-outline hover:border-primary text-primary flex items-center justify-center gap-1.5 transition-colors cursor-pointer text-xs font-bold uppercase tracking-wider"
                        :aria-label="isPaused ? 'Resume auto-sliding' : 'Pause auto-sliding'"
                    >
                        <span class="material-symbols-outlined text-base" x-text="isPaused ? 'play_arrow' : 'pause'" aria-hidden="true"></span>
                        <span x-text="isPaused ? 'Play' : 'Pause'"></span>
                    </button>
                    <button
                        type="button"
                        @click="prev(); startTimer();"
                        class="w-10 h-10 rounded-full bg-white border border-outline hover:border-primary text-primary flex items-center justify-center transition-colors cursor-pointer"
                        aria-label="Previous slide"
                    >
                        <span class="material-symbols-outlined text-xl" aria-hidden="true">arrow_back</span>
                    </button>
                    <button
                        type="button"
                        @click="next(); startTimer();"
                        class="w-10 h-10 rounded-full bg-white border border-outline hover:border-primary text-primary flex items-center justify-center transition-colors cursor-pointer"
                        aria-label="Next slide"
                    >
                        <span class="material-symbols-outlined text-xl" aria-hidden="true">arrow_forward</span>
                    </button>
                </div>
            </div>

            <!-- Topic Pills -->
            <div class="flex flex-wrap items-center gap-2 mb-6">
                <template x-for="(topic, idx) in topics" :key="idx">
                    <button
                        type="button"
                        @click="goTo(idx)"
                        class="min-h-[38px] px-4 py-1.5 rounded-full border text-xs font-bold transition-colors cursor-pointer"
                        :class="current === idx
                            ? 'bg-primary border-primary text-white'
                            : 'bg-white border-outline text-on-surface-variant hover:border-primary/60 hover:text-on-surface'"
                        x-text="topic"
                    ></button>
                </template>
            </div>

            <!-- Slider Track -->
            <div
                class="relative overflow-hidden rounded-[24px]"
                @mouseenter="isPaused = true"
                @mouseleave="isPaused = false"
                @focusin="isPaused = true"
                @focusout="isPaused = false"
            >
                <div
                    class="flex transition-transform duration-500 ease-out"
                    :style="`transform: translateX(-${current * 100}%);`"
                    aria-live="polite"
                >
                    @foreach($testimonialsList as $idx => $t)
                        <div class="w-full flex-shrink-0" role="group" aria-roledescription="slide" aria-label="Slide {{ $idx + 1 }} of {{ count($testimonialsList) }}" :aria-hidden="String(current !== {{ $idx }})">
                            <div class="paper-card p-7 sm:p-10 lg:p-12 grid lg:grid-cols-12 gap-8 items-center">
                                <div class="lg:col-span-8 space-y-6">
                                    <div class="flex flex-wrap items-center gap-2.5 text-xs">
                                        @if(!empty($t['tag']))
                                            <span class="px-3 py-1 rounded-full bg-surface-container border border-outline font-semibold text-primary">
                                                {{ $t['tag'] }}
                                            </span>
                                        @endif
                                        @if(!empty($t['metric_badge']))
                                            <span class="inline-flex items-center gap-1 px-3 py-1 rounded-full bg-lime-wash text-primary font-semibold">
                                                <span class="material-symbols-outlined text-sm" aria-hidden="true">{{ $t['metric_icon'] ?? 'trending_up' }}</span>
                                                {{ $t['metric_badge'] }}
                                            </span>
                                        @endif
                                    </div>

                                    <blockquote class="font-headline text-lg sm:text-xl lg:text-2xl text-on-surface font-semibold leading-snug tracking-[-0.01em]">
                                        "{{ $t['quote'] }}"
                                    </blockquote>

                                    <div class="pt-4 border-t border-outline flex items-center gap-3.5">
                                        <div class="w-11 h-11 rounded-full bg-primary text-primary-container flex items-center justify-center font-headline font-bold text-sm flex-shrink-0">
                                            {{ $t['initials'] ?? substr($t['name'] ?? 'G', 0, 2) }}
                                        </div>
                                        <div>
                                            <div class="font-headline font-bold text-on-surface text-sm sm:text-base">{{ $t['name'] }}</div>
                                            <p class="text-xs text-on-surface-variant">{{ $t['role'] }} · {{ $t['location'] }}</p>
                                        </div>
                                    </div>
                                </div>

                                <div class="lg:col-span-4 divide-y divide-outline border-t lg:border-t-0 lg:border-l border-outline lg:pl-8 pt-6 lg:pt-0">
                                    @if(!empty($t['stat_1_title']))
                                        <div class="pb-4 space-y-1">
                                            <div class="text-xs font-bold text-on-surface-variant uppercase tracking-wider">{{ $t['stat_1_title'] }}</div>
                                            <div class="font-headline font-bold text-on-surface text-lg">{{ $t['stat_1_value'] }}</div>
                                            <p class="text-xs text-primary font-medium">{{ $t['stat_1_sub'] }}</p>
                                        </div>
                                    @endif
                                    @if(!empty($t['stat_2_title']))
                                        <div class="pt-4 space-y-1">
                                            <div class="text-xs font-bold text-on-surface-variant uppercase tracking-wider">{{ $t['stat_2_title'] }}</div>
                                            <div class="font-headline font-bold text-on-surface text-base">{{ $t['stat_2_value'] }}</div>
                                            <p class="text-xs text-on-surface-variant font-medium">{{ $t['stat_2_sub'] }}</p>
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            <!-- Indicators -->
            <div class="flex items-center justify-between gap-4 mt-6">
                <div class="flex items-center gap-2">
                    <template x-for="(item, index) in total" :key="index">
                        <button
                            type="button"
                            @click="goTo(index)"
                            class="relative h-2 rounded-full overflow-hidden transition-all duration-300 cursor-pointer"
                            :class="current === index ? 'w-10 bg-primary/20' : 'w-2 bg-primary/15 hover:bg-primary/30'"
                            :aria-label="`Go to slide ${index + 1}`"
                        >
                            <div
                                x-show="current === index"
                                class="absolute inset-y-0 left-0 bg-primary rounded-full transition-all duration-100 ease-linear"
                                :style="`width: ${progress}%;`"
                            ></div>
                        </button>
                    </template>
                </div>

                <div class="text-xs font-medium text-on-surface-variant tabular-nums" x-text="`${String(current + 1).padStart(2, '0')} / ${String(total).padStart(2, '0')}`"></div>
            </div>
        </div>
    </section>
    @endif

    @php
        $faqsList = $faqs ?? [];
    @endphp

    {{-- 6 · Demo FAQs (Ruled Accordion Layout) --}}
    <section class="py-16 sm:py-24 bg-background border-b border-outline" x-data="{ activeFaq: 0 }">
        <div class="container mx-auto px-4 sm:px-6 max-w-7xl">
            <div class="grid lg:grid-cols-12 gap-10 lg:gap-14 items-start">
                <!-- Left Sticky Intro & Direct WhatsApp Link -->
                <div class="lg:col-span-4 lg:sticky lg:top-24 space-y-6">
                    <div class="space-y-3">
                        <h2 class="font-headline font-extrabold text-3xl sm:text-4xl lg:text-5xl leading-[1.02] tracking-[-0.04em] text-on-surface text-balance">
                            Questions before your demo.
                        </h2>
                        <p class="text-on-surface-variant text-sm sm:text-base leading-relaxed">
                            Setup, biometric hardware, Excel migration, and what to expect during the walkthrough.
                        </p>
                    </div>

                    @if(config('app.contact_phone'))
                        <div class="pt-5 border-t border-outline space-y-3">
                            <p class="text-sm font-medium text-on-surface">Have another question?</p>
                            <a
                                href="{{ $this->whatsAppUrl }}"
                                target="_blank"
                                rel="noopener"
                                class="inline-flex items-center justify-center gap-2 min-h-[44px] px-5 py-2.5 rounded-full bg-white border border-outline hover:border-primary text-primary font-headline font-bold text-xs uppercase tracking-wider transition-colors"
                            >
                                <span class="material-symbols-outlined text-base" aria-hidden="true">chat</span>
                                <span>Ask on WhatsApp</span>
                            </a>
                        </div>
                    @endif
                </div>

                <!-- Right Ruled FAQ Accordion (zero card boxes) -->
                <div class="lg:col-span-8">
                    @if(!empty($faqsList))
                        <div class="divide-y divide-outline border-t border-b border-outline">
                            @foreach($faqsList as $fIdx => $faq)
                                <div>
                                    <button
                                        type="button"
                                        id="faq-button-{{ $fIdx }}"
                                        @click="activeFaq = (activeFaq === {{ $fIdx }} ? null : {{ $fIdx }})"
                                        class="w-full py-5 sm:py-6 text-left flex items-center justify-between gap-4 cursor-pointer focus-visible:outline-offset-[-2px]"
                                        :aria-expanded="String(activeFaq === {{ $fIdx }})"
                                        aria-controls="faq-panel-{{ $fIdx }}"
                                    >
                                        <span class="font-headline font-bold text-base sm:text-lg text-on-surface leading-snug">
                                            {{ $faq['question'] }}
                                        </span>

                                        <span
                                            class="material-symbols-outlined text-2xl flex-shrink-0 transition-transform duration-200"
                                            :class="activeFaq === {{ $fIdx }} ? 'rotate-180 text-primary' : 'text-on-surface-variant'"
                                            aria-hidden="true"
                                        >expand_more</span>
                                    </button>

                                    <div
                                        id="faq-panel-{{ $fIdx }}"
                                        role="region"
                                        aria-labelledby="faq-button-{{ $fIdx }}"
                                        x-show="activeFaq === {{ $fIdx }}"
                                        x-cloak
                                        x-transition:enter="transition ease-out duration-200"
                                        x-transition:enter-start="opacity-0"
                                        x-transition:enter-end="opacity-100"
                                        x-transition:leave="transition ease-in duration-150"
                                        x-transition:leave-start="opacity-100"
                                        x-transition:leave-end="opacity-0"
                                        class="pb-6 text-sm sm:text-base text-on-surface-variant leading-relaxed max-w-[65ch]"
                                    >
                                        <p>{{ $faq['answer'] }}</p>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <div class="border-t border-b border-outline py-8 text-on-surface-variant text-sm">
                            No FAQs available at the moment. Please contact us if you have any questions.
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </section>

    {{-- 7 · Closing CTA Plate --}}
    <section class="py-16 sm:py-24 bg-white">
        <div class="container mx-auto px-4 sm:px-6 max-w-5xl">
            <div class="ink-plate p-8 sm:p-14 text-center space-y-6">
                <div class="space-y-3 max-w-2xl mx-auto">
                    <h2 class="font-headline font-extrabold text-3xl sm:text-5xl text-white tracking-[-0.04em] leading-[1.02] text-balance">
                        Ready to see FluxFitness live?
                    </h2>
                    <p class="text-white/80 text-sm sm:text-base leading-relaxed">
                        Schedule a 20-minute 1-on-1 walkthrough tailored to your gym floor, fee structure, and biometric setup.
                    </p>
                </div>

                <div class="flex flex-col sm:flex-row items-center justify-center gap-3 pt-2">
                    <button
                        type="button"
                        onclick="const el = document.getElementById('name'); if (el) { el.scrollIntoView({ behavior: 'smooth', block: 'center' }); setTimeout(() => el.focus({ preventScroll: true }), 350); }"
                        class="w-full sm:w-auto min-h-[52px] px-7 py-4 bg-primary-container hover:bg-primary-fixed-dim active:scale-[0.98] text-on-primary-container font-headline font-bold text-sm rounded-full transition-all uppercase tracking-wider cursor-pointer inline-flex items-center justify-center gap-2 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-container"
                    >
                        <span>Schedule Free Demo</span>
                        <span class="material-symbols-outlined text-base" aria-hidden="true">arrow_upward</span>
                    </button>

                    @if(config('app.contact_phone'))
                        <a
                            href="{{ $this->whatsAppUrl }}"
                            target="_blank"
                            rel="noopener"
                            class="w-full sm:w-auto min-h-[52px] px-7 py-4 bg-transparent hover:bg-white/10 active:scale-[0.98] border border-white/25 text-white font-headline font-bold text-sm rounded-full transition-all uppercase tracking-wider inline-flex items-center justify-center gap-2 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-container"
                        >
                            <span class="material-symbols-outlined text-base" aria-hidden="true">chat</span>
                            <span>Chat on WhatsApp</span>
                        </a>
                    @endif
                </div>

                <div class="pt-6 border-t border-white/15 flex flex-wrap items-center justify-center gap-x-6 gap-y-2 text-xs text-white/80 font-medium">
                    <span class="inline-flex items-center gap-1.5">
                        <span class="material-symbols-outlined text-primary-container text-base" aria-hidden="true">check_circle</span>
                        No credit card required
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="material-symbols-outlined text-primary-container text-base" aria-hidden="true">check_circle</span>
                        Excel &amp; CSV data import
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="material-symbols-outlined text-primary-container text-base" aria-hidden="true">check_circle</span>
                        Works on any phone or PC
                    </span>
                </div>
            </div>
        </div>
    </section>
</div>
