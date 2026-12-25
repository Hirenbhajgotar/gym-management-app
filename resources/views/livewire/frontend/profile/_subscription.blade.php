<!-- Current Subscription Status -->
@if ($this->subscription && $this->subscription->isActive())
    <section id="subscription-status" aria-labelledby="subscription-heading" class="ink-plate p-6 sm:p-8 space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="subscription-heading" class="font-headline font-bold text-lg text-inverse-on-surface">Subscription</h2>
            <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-primary-container text-on-primary-container capitalize">
                {{ $this->subscription->status->value }}
            </span>
        </div>

        <div class="grid sm:grid-cols-3 gap-6">
            <div class="space-y-1">
                <p class="text-xs font-medium text-inverse-on-surface/70">Plan</p>
                <p class="font-headline font-extrabold text-2xl text-inverse-on-surface tracking-tight">
                    {{ $this->currentPlan?->name ?? 'Custom Plan' }}
                </p>
            </div>

            <div class="space-y-1">
                <p class="text-xs font-medium text-inverse-on-surface/70">Billing</p>
                <p class="font-headline font-bold text-xl text-inverse-on-surface tabular-nums">
                    {{ $this->subscription->currency->getSymbol() ?? '₹' }}{{ number_format((float) $this->subscription->price, 2) }}
                    <span class="text-xs font-body font-medium text-inverse-on-surface/70">/ {{ $this->subscription->billing_cycle }}</span>
                </p>
            </div>

            <div class="space-y-1">
                @if ($this->subscription->isOnTrial())
                    <p class="text-xs font-medium text-inverse-on-surface/70">Trial remaining</p>
                    <p class="font-headline font-bold text-xl text-primary-container tabular-nums">
                        {{ $this->subscription->trialDaysLeft() }} days left
                    </p>
                @else
                    <p class="text-xs font-medium text-inverse-on-surface/70">Next billing date</p>
                    <p class="font-headline font-bold text-xl text-inverse-on-surface tabular-nums">
                        {{ $this->subscription->current_period_end?->format('M d, Y') ?? 'N/A' }}
                    </p>
                @endif
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-3 pt-5 border-t border-white/15">
            <button wire:click="renewPlan" wire:loading.attr="disabled"
                class="inline-flex items-center justify-center gap-2 bg-primary-container hover:bg-primary-fixed-dim text-on-primary-container font-semibold text-sm px-5 py-2.5 rounded-full transition-colors disabled:opacity-60 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-container focus-visible:ring-offset-2 focus-visible:ring-offset-primary">
                <span wire:loading.remove wire:target="renewPlan">Renew subscription</span>
                <span wire:loading.flex wire:target="renewPlan" class="items-center gap-2">
                    <svg class="w-4 h-4 animate-spin text-on-primary-container" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                    </svg>
                    <span>Processing…</span>
                </span>
            </button>

            <a href="#available-plans"
                class="inline-flex items-center gap-1.5 px-4 py-2.5 text-sm font-medium text-inverse-on-surface/90 hover:text-primary-container transition-colors">
                <span>Compare plans</span>
                <span class="material-symbols-outlined text-base" aria-hidden="true">arrow_downward</span>
            </a>
        </div>
    </section>

@elseif($this->subscription && $this->subscription->isExpired())
    <section id="subscription-status" aria-labelledby="subscription-heading" class="paper-card p-6 sm:p-8 flex flex-col sm:flex-row sm:items-center justify-between gap-5 border-danger/30">
        <div class="space-y-1.5">
            <div class="flex items-center gap-2.5">
                <h2 id="subscription-heading" class="font-headline font-bold text-lg text-primary">Subscription expired</h2>
                <span class="px-2.5 py-0.5 rounded-full text-xs font-medium bg-danger-container text-on-danger-container">Expired</span>
            </div>
            <p class="text-sm text-on-surface-variant max-w-lg leading-relaxed">
                Your subscription period has ended. Renew to restore biometric check-in, attendance, and member management access.
            </p>
        </div>

        <button wire:click="renewPlan" wire:loading.attr="disabled"
            class="inline-flex items-center justify-center gap-2 bg-danger hover:bg-danger/90 text-on-danger font-semibold text-sm px-5 py-2.5 rounded-full transition-colors shrink-0 cursor-pointer disabled:opacity-60 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-danger focus-visible:ring-offset-2">
            <span wire:loading.remove wire:target="renewPlan">Renew subscription</span>
            <span wire:loading.flex wire:target="renewPlan" class="items-center gap-2">
                <svg class="w-4 h-4 animate-spin text-on-danger" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                </svg>
                <span>Renewing…</span>
            </span>
        </button>
    </section>

@else
    <section id="subscription-status" aria-labelledby="subscription-heading" class="paper-card p-6 sm:p-8 flex flex-col sm:flex-row sm:items-center justify-between gap-5">
        <div class="space-y-1.5">
            <div class="flex items-center gap-2.5">
                <h2 id="subscription-heading" class="font-headline font-bold text-lg text-primary">No active subscription</h2>
                <span class="px-2.5 py-0.5 rounded-full text-xs font-medium bg-warning-container text-on-warning-container">Inactive</span>
            </div>
            <p class="text-sm text-on-surface-variant max-w-lg leading-relaxed">
                Choose a plan below to enable automated WhatsApp reminders, GST billing, and biometric member check-ins.
            </p>
        </div>

        <a href="#available-plans"
            class="inline-flex items-center justify-center gap-1.5 px-5 py-2.5 rounded-full bg-primary-container hover:bg-primary-fixed-dim text-on-primary-container font-semibold text-sm shrink-0 transition-colors">
            <span>View plans</span>
        </a>
    </section>
@endif
