@extends('layouts.checkout')

@php
    $isPending = isset($isPendingRenewal) && $isPendingRenewal;
    $isRenewal = $checkoutType === 'renewal';
    $isUpgrade = $checkoutType === 'upgrade';
    $isRegistration = $checkoutType === 'gym_owner_registration';
    $trialDaysCount = isset($trialDays) ? (int) $trialDays : 0;
    $hasPriorTrial = isset($hasUsedTrial) && $hasUsedTrial;
    $currencyCode = $plan->currency?->value ?? 'INR';
    $currencySymbol = $plan->currency?->getSymbol() ?? '₹';
    $billingCycle = isset($subscription) && $subscription->billing_cycle
        ? (string) $subscription->billing_cycle
        : 'yearly';
    $billingLabel = $billingCycle === 'monthly' ? 'month' : 'year';
    $isFreeTrialToday = $trialDaysCount > 0 && (int) $amount === 0;
    $formattedAmount = number_format(((int) $amount) / 100, 2);

    $pageTitle = $isPending
        ? 'Complete renewal'
        : ($isRenewal
            ? 'Renew subscription'
            : ($isUpgrade
                ? 'Upgrade plan'
                : ($isRegistration
                    ? 'Complete registration'
                    : 'Start subscription')));

    $subtitle = $isRenewal
        ? 'Renew to keep member check-ins, billing, and reminders active without interruption.'
        : ($isUpgrade
            ? 'Switch to a higher tier for additional capacity and gym management tools.'
            : ($isRegistration
                ? 'Complete payment to activate ' . ($gymName ?? 'your gym') . ' and open your dashboard.'
                : 'Review your plan details and complete payment to activate your subscription.'));

    $backUrl = $isRegistration ? route('gym.register') : route('profile');
    $backLabel = $isRegistration ? 'Back to registration' : 'Back to profile';

    $ctaLabel = $isFreeTrialToday
        ? 'Start free trial'
        : ($isPending
            ? 'Complete renewal'
            : 'Pay ' . $currencySymbol . $formattedAmount);

    $planFeatures = $plan->relationLoaded('features')
        ? $plan->features->take(6)
        : $plan->features()->take(6)->get();
@endphp

@section('title', $pageTitle . ' - ' . config('app.name'))

@section('success-message', $isPending
    ? 'Your subscription renewal has been completed successfully.'
    : 'Your subscription has been ' . ($isRenewal ? 'renewed' : ($isUpgrade ? 'upgraded' : 'activated')) . ' successfully.')

@section('redirect-message', $isRegistration ? 'Finishing setup...' : 'Redirecting to your account...')

@section('content')
    <div class="w-full max-w-5xl">
        <!-- Minimal Header -->
        <header class="flex items-center justify-between gap-4 pb-6 mb-10 border-b border-outline">
            <a href="{{ route('home') }}"
                class="group inline-flex items-center gap-2 shrink-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 rounded-md">
                <span class="material-symbols-outlined filled text-2xl text-primary transition-transform duration-300 group-hover:rotate-12" aria-hidden="true">all_inclusive</span>
                <span class="font-headline font-extrabold text-lg sm:text-xl tracking-tight text-primary">FluxFitness<span class="text-primary-container">.</span></span>
            </a>

            <a href="{{ $backUrl }}"
                class="inline-flex items-center gap-1.5 text-sm font-medium text-on-surface-variant hover:text-primary underline-offset-4 hover:underline transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 rounded-md">
                <span class="material-symbols-outlined text-base" aria-hidden="true">arrow_back</span>
                <span>{{ $backLabel }}</span>
            </a>
        </header>

        <!-- Inline Payment Status Notices -->
        <div id="payment-dismissed-notice" role="status"
            class="hidden mb-8 px-4 py-3.5 rounded-2xl bg-warning-container text-on-warning-container text-sm leading-relaxed">
            <p class="font-semibold">Payment paused — no amount was charged.</p>
            <p class="text-on-warning-container/85">Click the button in the order summary whenever you're ready to continue.</p>
        </div>

        <div id="sdk-error-notice" role="alert"
            class="hidden mb-8 px-4 py-3.5 rounded-2xl bg-danger-container text-on-danger-container text-sm leading-relaxed">
            <p class="font-semibold">Payment gateway failed to load.</p>
            <p class="text-on-danger-container/85">Check your connection and refresh this page to try again.</p>
        </div>

        <!-- 2-Column Checkout Layout -->
        <main class="grid lg:grid-cols-12 gap-10 lg:gap-12 items-start">
            <!-- Left Column: Flat Editorial Plan Ledger (no card-inside-card) -->
            <section aria-labelledby="checkout-heading" class="lg:col-span-7">
                <div class="space-y-2.5">
                    <h1 id="checkout-heading" class="font-headline font-extrabold text-3xl sm:text-4xl text-primary tracking-[-0.04em] leading-[1.05]">
                        {{ $pageTitle }}
                    </h1>
                    <p class="text-sm sm:text-base text-on-surface-variant max-w-[54ch] leading-relaxed">
                        {{ $subtitle }}
                    </p>
                </div>

                <!-- Ruled Order Details -->
                <dl class="mt-8 border-t border-outline divide-y divide-outline text-sm">
                    @if ($isUpgrade && isset($subscription) && $subscription->plan)
                        <div class="py-4 flex items-baseline justify-between gap-4">
                            <dt class="text-on-surface-variant">Current plan</dt>
                            <dd class="text-right text-on-surface-variant line-through tabular-nums">
                                {{ $subscription->plan->name }} · {{ $subscription->currency?->getSymbol() ?? $currencySymbol }}{{ number_format((float) ($subscription->plan->price_yearly ?? 0), 2) }}/year
                            </dd>
                        </div>
                    @endif

                    <div class="py-5 flex items-start justify-between gap-4">
                        <div class="space-y-1 min-w-0">
                            <dt class="font-headline font-bold text-xl text-primary">
                                {{ $plan->name }}
                            </dt>
                            @if (!empty($plan->brief_description))
                                <dd class="text-sm text-on-surface-variant max-w-[46ch] leading-relaxed">
                                    {{ $plan->brief_description }}
                                </dd>
                            @endif
                        </div>
                        <span class="text-xs font-semibold uppercase tracking-[0.12em] text-on-surface-variant shrink-0 pt-1">
                            {{ $billingCycle }}
                        </span>
                    </div>

                    @if ($isRegistration && !empty($gymName))
                        <div class="py-4 flex items-baseline justify-between gap-4">
                            <dt class="text-on-surface-variant">Gym</dt>
                            <dd class="font-semibold text-primary text-right truncate">{{ $gymName }}</dd>
                        </div>
                    @endif

                    @if ($isRenewal && isset($subscription) && $subscription->current_period_end)
                        <div class="py-4 flex items-baseline justify-between gap-4">
                            <dt class="text-on-surface-variant">Current period ends</dt>
                            <dd class="font-semibold text-primary tabular-nums text-right">
                                {{ $subscription->current_period_end->format('M d, Y') }}
                            </dd>
                        </div>
                    @endif
                </dl>

                <!-- Trial / Eligibility Note -->
                @if ($trialDaysCount > 0)
                    <div class="mt-6 px-4 py-3 rounded-2xl bg-success-container text-on-success-container text-sm leading-relaxed">
                        <span class="font-semibold">{{ $trialDaysCount }}-day free trial included.</span>
                        @if ($isFreeTrialToday)
                            No payment is due today.
                        @else
                            You'll be billed {{ $currencySymbol }}{{ number_format((float) $plan->price_yearly, 2) }}/year after the trial ends.
                        @endif
                    </div>
                @elseif ($checkoutType === 'new' && $hasPriorTrial)
                    <div class="mt-6 px-4 py-3 rounded-2xl bg-surface-container text-on-surface text-sm leading-relaxed">
                        Your account has already used its free trial, so this checkout starts a paid subscription today.
                    </div>
                @endif

                <!-- Included Features -->
                @if ($planFeatures->isNotEmpty())
                    <div class="mt-10 pt-6 border-t border-outline">
                        <h2 class="font-headline font-bold text-sm text-primary mb-4">
                            Included in {{ $plan->name }}
                        </h2>
                        <ul class="grid sm:grid-cols-2 gap-x-6 gap-y-2.5 text-sm text-on-surface">
                            @foreach ($planFeatures as $feature)
                                <li class="flex items-start gap-2">
                                    <span class="material-symbols-outlined text-primary text-base shrink-0 mt-0.5" aria-hidden="true">check</span>
                                    <span class="leading-snug">{!! $feature->brief_description !!}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </section>

            <!-- Right Column: Forest Ink Order Summary Plate -->
            <aside aria-labelledby="summary-heading" class="lg:col-span-5 lg:sticky lg:top-8 ink-plate p-6 sm:p-8 space-y-6">
                <div class="flex items-baseline justify-between gap-3">
                    <h2 id="summary-heading" class="font-headline font-bold text-lg text-inverse-on-surface">
                        Order summary
                    </h2>
                    <span class="text-xs font-medium text-inverse-on-surface/65 uppercase tracking-[0.12em]">
                        {{ $currencyCode }}
                    </span>
                </div>

                <dl class="space-y-3.5 text-sm">
                    <div class="flex items-start justify-between gap-4">
                        <dt class="text-inverse-on-surface/80">
                            {{ $plan->name }}
                            <span class="block text-xs text-inverse-on-surface/60 capitalize">{{ $billingCycle }} billing</span>
                        </dt>
                        <dd class="font-semibold text-inverse-on-surface tabular-nums shrink-0">
                            @if ($isFreeTrialToday)
                                Free
                            @else
                                {{ $currencySymbol }}{{ $formattedAmount }}
                            @endif
                        </dd>
                    </div>

                    @if ($isRegistration && !empty($user_name))
                        <div class="flex items-baseline justify-between gap-4">
                            <dt class="text-inverse-on-surface/80">Account holder</dt>
                            <dd class="font-medium text-inverse-on-surface truncate max-w-[180px]">{{ $user_name }}</dd>
                        </div>
                    @endif

                    <div class="flex items-baseline justify-between gap-4 pt-5 border-t border-white/15">
                        <dt class="font-semibold text-inverse-on-surface">Due today</dt>
                        <dd class="text-right">
                            <span class="font-headline font-extrabold text-3xl sm:text-4xl text-primary-container tracking-[-0.03em] tabular-nums">
                                @if ($isFreeTrialToday)
                                    Free
                                @else
                                    {{ $currencySymbol }}{{ $formattedAmount }}
                                @endif
                            </span>
                            @if ($trialDaysCount > 0 && (int) $amount > 0)
                                <span class="block text-xs text-inverse-on-surface/65 mt-1 tabular-nums">
                                    Then {{ $currencySymbol }}{{ number_format((float) $plan->price_yearly, 2) }}/year
                                </span>
                            @elseif (!$isFreeTrialToday)
                                <span class="block text-xs text-inverse-on-surface/65 mt-1">
                                    per {{ $billingLabel }}
                                </span>
                            @endif
                        </dd>
                    </div>
                </dl>

                <div class="space-y-3 pt-1">
                    <button id="rzp-button" type="button"
                        class="w-full inline-flex items-center justify-center gap-2 bg-primary-container hover:bg-primary-fixed-dim text-on-primary-container font-headline font-bold text-sm py-4 px-6 rounded-full transition-colors cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-container focus-visible:ring-offset-2 focus-visible:ring-offset-primary">
                        <span id="button-text" class="tabular-nums">{{ $ctaLabel }}</span>
                    </button>

                    <p class="text-center text-xs text-inverse-on-surface/65 leading-relaxed">
                        Processed by Razorpay · UPI, cards, net banking, wallets
                    </p>
                </div>
            </aside>
        </main>
    </div>
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const payButton = document.getElementById('rzp-button');
            const buttonText = document.getElementById('button-text');
            const dismissedNotice = document.getElementById('payment-dismissed-notice');
            const sdkErrorNotice = document.getElementById('sdk-error-notice');
            let isProcessing = false;

            const setProcessingState = function() {
                if (!payButton) return;
                payButton.disabled = true;
                if (buttonText) {
                    buttonText.innerHTML =
                        '<span class="inline-flex items-center gap-2">' +
                        '<svg class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24" aria-hidden="true">' +
                        '<circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>' +
                        '<path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>' +
                        '</svg>' +
                        '<span>Verifying payment…</span>' +
                        '</span>';
                }
            };

            if (typeof Razorpay === 'undefined') {
                if (sdkErrorNotice) {
                    sdkErrorNotice.classList.remove('hidden');
                }
                if (payButton) {
                    payButton.disabled = true;
                }
                return;
            }

            const options = {
                key: @js($key),
                amount: @js((string) $amount),
                currency: @js($currencyCode),
                order_id: @js($orderId),
                name: @js(config('app.name')),
                description: @js($isRegistration
                    ? 'Gym Owner Registration'
                    : ($isRenewal
                        ? 'Subscription Renewal'
                        : ($isUpgrade
                            ? 'Subscription Upgrade'
                            : 'New Subscription'))),
                prefill: {
                    @if ($isRegistration && isset($user_name))
                        name: @js($user_name),
                        email: "",
                    @elseif (auth()->check())
                        name: @js(auth()->user()->name),
                        email: @js(auth()->user()->email),
                    @else
                        name: "",
                        email: "",
                    @endif
                },
                theme: {
                    color: "#16351f"
                },
                handler: function(response) {
                    if (isProcessing) return;
                    isProcessing = true;

                    if (dismissedNotice) {
                        dismissedNotice.classList.add('hidden');
                    }
                    setProcessingState();

                    const overlay = document.getElementById('loading-overlay');
                    if (overlay) {
                        overlay.classList.remove('hidden');
                    }

                    const form = document.createElement('form');
                    form.action = @js($isRegistration ? route('gym-owner.verify-payment') : route('subscriptions.verify-payment'));
                    form.method = 'POST';

                    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
                    const fields = {
                        _token: csrfMeta ? csrfMeta.getAttribute('content') : '',
                        razorpay_payment_id: response.razorpay_payment_id,
                        razorpay_order_id: response.razorpay_order_id,
                        razorpay_signature: response.razorpay_signature,
                    };

                    Object.entries(fields).forEach(function([name, value]) {
                        const input = document.createElement('input');
                        input.type = 'hidden';
                        input.name = name;
                        input.value = value;
                        form.appendChild(input);
                    });

                    document.body.appendChild(form);
                    form.submit();
                },
                modal: {
                    ondismiss: function() {
                        if (!isProcessing && dismissedNotice) {
                            dismissedNotice.classList.remove('hidden');
                        }
                    }
                }
            };

            const rzp = new Razorpay(options);

            if (payButton) {
                payButton.addEventListener('click', function(e) {
                    e.preventDefault();
                    if (!isProcessing) {
                        if (dismissedNotice) {
                            dismissedNotice.classList.add('hidden');
                        }
                        rzp.open();
                    }
                });
            }

            // Auto-open the payment modal shortly after load
            setTimeout(function() {
                if (!isProcessing) {
                    rzp.open();
                }
            }, 500);
        });
    </script>
@endpush
