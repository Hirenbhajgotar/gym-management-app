<!-- Available Plans (direct grid on ground, no outer wrapper card) -->
<section id="available-plans" aria-labelledby="available-plans-heading" class="space-y-4">
    <div class="flex flex-col sm:flex-row sm:items-baseline justify-between gap-1">
        <h2 id="available-plans-heading" class="font-headline font-bold text-lg text-primary">Available plans</h2>
        <p class="text-xs text-on-surface-variant">Billed annually. Change your tier anytime.</p>
    </div>

    <div class="grid md:grid-cols-2 gap-5">
        @forelse ($this->plans as $plan)
            @php
                $isCurrent = $this->currentPlan && $this->currentPlan->id === $plan->id;
                $monthlyEquivalent = (float) ($plan->price_monthly > 0 ? $plan->price_monthly : ($plan->price_yearly > 0 ? $plan->price_yearly / 12 : 0));
            @endphp
            <article wire:key="plan-{{ $plan->id }}" class="rounded-3xl p-6 border flex flex-col justify-between transition-colors {{ $isCurrent ? 'bg-lime-wash/55 border-primary' : 'bg-white border-outline hover:border-primary/40' }}">
                <div class="space-y-4">
                    <div class="flex items-start justify-between gap-2">
                        <div class="space-y-1">
                            <h3 class="font-headline font-bold text-lg text-primary">{{ $plan->name }}</h3>
                            <p class="text-xs text-on-surface-variant line-clamp-2 leading-relaxed">{{ $plan->brief_description }}</p>
                        </div>
                        @if ($isCurrent)
                            <span class="px-2.5 py-0.5 rounded-full text-xs font-medium bg-primary text-primary-container shrink-0">Current</span>
                        @elseif (!empty($plan->badge))
                            <span class="px-2.5 py-0.5 rounded-full text-xs font-medium bg-primary-container text-on-primary-container shrink-0">{{ $plan->badge }}</span>
                        @endif
                    </div>

                    <div class="space-y-1">
                        @if ($plan->isFree())
                            <p class="font-headline font-extrabold text-3xl text-primary">Free</p>
                            <p class="text-xs text-on-surface-variant">No credit card required</p>
                        @else
                            <p class="tabular-nums">
                                <span class="font-headline font-extrabold text-3xl text-primary">
                                    {{ $plan->currency->getSymbol() }}{{ number_format((float) $plan->price_yearly) }}
                                </span>
                                <span class="text-xs font-medium text-on-surface-variant">/ year</span>
                            </p>
                            <p class="text-xs text-on-surface-variant tabular-nums">
                                {{ $plan->currency->getSymbol() }}{{ number_format($monthlyEquivalent, 0) }}/month equivalent
                            </p>
                        @endif

                        @if ($plan->hasTrial())
                            <p class="pt-1 text-xs font-semibold text-success">
                                {{ $plan->trial_days }}-day free trial
                            </p>
                        @endif
                    </div>

                    <ul class="space-y-2 py-4 border-t border-outline-variant text-xs">
                        @foreach ($plan->features->take(4) as $feature)
                            <li class="flex items-start gap-2 text-on-surface">
                                <span class="material-symbols-outlined text-success text-base shrink-0 mt-px" aria-hidden="true">check</span>
                                <span>{!! $feature->brief_description !!}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>

                <div class="pt-3 border-t border-outline-variant">
                    @if ($isCurrent)
                        @if ($this->subscription && $this->subscription->isOnTrial())
                            <button wire:click="renewPlan" wire:loading.attr="disabled"
                                class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-primary-container hover:bg-primary-fixed-dim text-on-primary-container font-semibold text-sm rounded-full transition-colors cursor-pointer disabled:opacity-60 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2">
                                <span wire:loading.remove wire:target="renewPlan">Convert trial to paid</span>
                                <span wire:loading.flex wire:target="renewPlan" class="items-center gap-2">
                                    <svg class="w-4 h-4 animate-spin text-on-primary-container" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                    </svg>
                                    <span>Converting…</span>
                                </span>
                            </button>
                        @else
                            <button disabled class="w-full inline-flex items-center justify-center px-4 py-2.5 bg-surface-container text-on-surface-variant font-medium text-sm rounded-full cursor-not-allowed">
                                Current plan
                            </button>
                        @endif
                    @elseif($this->subscription && $this->subscription->isActive())
                        <button wire:click="upgradePlan({{ $plan->id }})" wire:loading.attr="disabled"
                            class="w-full inline-flex items-center justify-center gap-1.5 px-4 py-2.5 bg-primary hover:bg-primary-dim text-on-primary font-semibold text-sm rounded-full transition-colors cursor-pointer disabled:opacity-60 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2">
                            <span wire:loading.remove wire:target="upgradePlan({{ $plan->id }})">Upgrade to {{ $plan->name }}</span>
                            <span wire:loading.flex wire:target="upgradePlan({{ $plan->id }})" class="items-center gap-2">
                                <svg class="w-4 h-4 animate-spin text-on-primary" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                </svg>
                                <span>Upgrading…</span>
                            </span>
                        </button>
                    @else
                        @php
                            $btnLabel = 'Select plan';
                            if ($plan->isFree()) {
                                $btnLabel = 'Get started free';
                            } elseif ($plan->hasTrial() && !$this->hasUsedTrial) {
                                $btnLabel = "Start {$plan->trial_days}-day trial";
                            }
                        @endphp
                        <button wire:click="selectPlan({{ $plan->id }}, '{{ \App\Enums\RecurringFrequency::YEARLY->value }}')" wire:loading.attr="disabled"
                            class="w-full inline-flex items-center justify-center gap-1.5 px-4 py-2.5 bg-primary-container hover:bg-primary-fixed-dim text-on-primary-container font-semibold text-sm rounded-full transition-colors cursor-pointer disabled:opacity-60 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2">
                            <span wire:loading.remove wire:target="selectPlan({{ $plan->id }}, '{{ \App\Enums\RecurringFrequency::YEARLY->value }}')">{{ $btnLabel }}</span>
                            <span wire:loading.flex wire:target="selectPlan({{ $plan->id }}, '{{ \App\Enums\RecurringFrequency::YEARLY->value }}')" class="items-center gap-2">
                                <svg class="w-4 h-4 animate-spin text-on-primary-container" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                </svg>
                                <span>Processing…</span>
                            </span>
                        </button>
                    @endif
                </div>
            </article>
        @empty
            <div class="col-span-full paper-card p-8 text-center">
                <p class="text-sm text-on-surface-variant">No subscription plans are currently available.</p>
            </div>
        @endforelse
    </div>
</section>
