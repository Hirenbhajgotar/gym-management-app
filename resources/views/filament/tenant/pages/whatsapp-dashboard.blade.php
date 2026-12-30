<x-filament-panels::page>
<style>
    /* Filament's panel stylesheet ships primary/danger/gray only. These scoped
       tokens carry the remaining semantic tones for this page, in both themes. */
    .wa-dash-page ::selection { background-color: rgba(var(--primary-500), 0.18); }
    .dark .wa-dash-page ::selection { background-color: rgba(var(--primary-400), 0.3); }

    .wa-dash-num { font-variant-numeric: tabular-nums; }

    .wa-dash-notice {
        margin-bottom: 1.25rem;
        --wa-notice-bg: rgba(var(--primary-50), 1);
        --wa-notice-border: rgba(var(--primary-200), 1);
        --wa-notice-fg: rgba(var(--primary-900), 1);
        --wa-notice-icon-bg: rgba(var(--primary-100), 1);
        --wa-notice-icon-fg: rgba(var(--primary-700), 1);
        background-color: var(--wa-notice-bg);
        border: 1px solid var(--wa-notice-border);
    }
    .wa-dash-notice--danger {
        --wa-notice-bg: rgba(var(--danger-50), 1);
        --wa-notice-border: rgba(var(--danger-200), 1);
        --wa-notice-fg: rgba(var(--danger-900), 1);
        --wa-notice-icon-bg: rgba(var(--danger-100), 1);
        --wa-notice-icon-fg: rgba(var(--danger-700), 1);
    }
    .wa-dash-notice--warning {
        --wa-notice-bg: rgba(var(--warning-50), 1);
        --wa-notice-border: rgba(var(--warning-200), 1);
        --wa-notice-fg: rgba(var(--warning-900), 1);
        --wa-notice-icon-bg: rgba(var(--warning-100), 1);
        --wa-notice-icon-fg: rgba(var(--warning-800), 1);
    }
    .dark .wa-dash-notice--danger {
        --wa-notice-bg: rgba(var(--danger-950), 0.4);
        --wa-notice-border: rgba(var(--danger-500), 0.3);
        --wa-notice-fg: rgba(var(--danger-300), 1);
        --wa-notice-icon-bg: rgba(var(--danger-700), 0.4);
        --wa-notice-icon-fg: rgba(var(--danger-300), 1);
    }
    .dark .wa-dash-notice--warning {
        --wa-notice-bg: rgba(var(--warning-950), 0.4);
        --wa-notice-border: rgba(var(--warning-500), 0.3);
        --wa-notice-fg: rgba(var(--warning-300), 1);
        --wa-notice-icon-bg: rgba(var(--warning-800), 0.4);
        --wa-notice-icon-fg: rgba(var(--warning-300), 1);
    }
    .dark .wa-dash-notice {
        --wa-notice-bg: rgba(var(--primary-950), 0.45);
        --wa-notice-border: rgba(var(--primary-500), 0.3);
        --wa-notice-fg: rgba(var(--primary-300), 1);
        --wa-notice-icon-bg: rgba(var(--primary-700), 0.4);
        --wa-notice-icon-fg: rgba(var(--primary-300), 1);
    }
    .wa-dash-notice-icon {
        display: flex;
        align-items: center;
        justify-content: center;
        width: 2.5rem;
        height: 2.5rem;
        flex-shrink: 0;
        border-radius: 0.75rem;
        background-color: var(--wa-notice-icon-bg);
        color: var(--wa-notice-icon-fg);
    }
    .wa-dash-notice-title { color: var(--wa-notice-fg); }
    .wa-dash-notice-body { color: #4b5563; }
    .dark .wa-dash-notice-body { color: #d1d5db; }

    .wa-dash-stats { display: grid; grid-template-columns: repeat(1, minmax(0, 1fr)); }
    @media (min-width: 640px) {
        .wa-dash-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .wa-dash-stat:nth-child(n + 3) { border-top: 1px solid rgba(17, 24, 39, 0.08); }
        .wa-dash-stat:nth-child(even) { border-left: 1px solid rgba(17, 24, 39, 0.08); }
    }
    @media (min-width: 1280px) {
        .wa-dash-stats { grid-template-columns: repeat(4, minmax(0, 1fr)); }
        .wa-dash-stat:nth-child(n + 3) { border-top: 0; }
        .wa-dash-stat:nth-child(n + 2) { border-left: 1px solid rgba(17, 24, 39, 0.08); }
    }
    .dark .wa-dash-stat { border-color: rgba(255, 255, 255, 0.1); }
    .wa-dash-stat { padding: 1.25rem 1.5rem; }
    .wa-dash-stat-label { color: #6b7280; }
    .dark .wa-dash-stat-label { color: #9ca3af; }
    .wa-dash-stat-value { font-variant-numeric: tabular-nums; letter-spacing: -0.02em; color: #111827; }
    .dark .wa-dash-stat-value { color: #f9fafb; }
    .wa-dash-stat-desc { color: #6b7280; }
    .dark .wa-dash-stat-desc { color: #9ca3af; }
    .wa-dash-stat-icon--primary { color: rgba(var(--primary-600), 1); }
    .wa-dash-stat-icon--success { color: rgba(var(--success-600), 1); }
    .wa-dash-stat-icon--danger { color: rgba(var(--danger-600), 1); }
    .wa-dash-stat-icon--info { color: rgba(var(--info-600), 1); }
    .dark .wa-dash-stat-icon--primary { color: rgba(var(--primary-400), 1); }
    .dark .wa-dash-stat-icon--success { color: rgba(var(--success-400), 1); }
    .dark .wa-dash-stat-icon--danger { color: rgba(var(--danger-400), 1); }
    .dark .wa-dash-stat-icon--info { color: rgba(var(--info-400), 1); }

    .wa-dash-progress-track {
        height: 0.75rem;
        border-radius: 9999px;
        overflow: hidden;
        background-color: #e5e7eb;
    }
    .dark .wa-dash-progress-track { background-color: rgba(255, 255, 255, 0.14); }
    .wa-dash-progress-fill {
        height: 100%;
        border-radius: 9999px;
        background-color: rgba(var(--primary-600), 1);
        transition: width 300ms ease-out;
    }
    .wa-dash-progress-fill--low { background-color: rgba(var(--danger-600), 1); }
    .wa-dash-progress-fill--mid { background-color: rgba(var(--warning-500), 1); }

    .wa-dash-action {
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        gap: 1.5rem;
        padding: 1.25rem;
        border: 1px solid #e5e7eb;
        border-radius: 1rem;
        background-color: #fff;
        transition: border-color 180ms ease-out, box-shadow 180ms ease-out, transform 180ms ease-out;
    }
    .dark .wa-dash-action {
        border-color: rgba(255, 255, 255, 0.1);
        background-color: rgba(17, 24, 39, 0.6);
    }
    .wa-dash-action:hover {
        border-color: rgba(var(--primary-500), 1);
        box-shadow: 0 4px 14px rgba(15, 23, 42, 0.1);
        transform: translateY(-2px);
    }
    .dark .wa-dash-action:hover {
        border-color: rgba(var(--primary-400), 1);
        box-shadow: 0 8px 24px rgba(0, 0, 0, 0.4);
    }
    .wa-dash-action:focus-visible { outline: 2px solid rgba(var(--primary-500), 1); outline-offset: 2px; }
    .dark .wa-dash-action:focus-visible { outline-color: rgba(var(--primary-400), 1); }
    .wa-dash-action-icon {
        display: flex;
        align-items: center;
        justify-content: center;
        width: 2.75rem;
        height: 2.75rem;
        border-radius: 0.75rem;
        background-color: rgba(var(--primary-100), 1);
        color: rgba(var(--primary-700), 1);
    }
    .dark .wa-dash-action-icon { background-color: rgba(var(--primary-700), 0.25); color: rgba(var(--primary-300), 1); }
    .wa-dash-action-arrow { color: rgba(var(--gray-400), 1); transition: color 180ms ease-out, transform 180ms ease-out; }
    .wa-dash-action:hover .wa-dash-action-arrow { color: rgba(var(--primary-500), 1); transform: translateX(2px); }
    .dark .wa-dash-action:hover .wa-dash-action-arrow { color: rgba(var(--primary-400), 1); }
    .wa-dash-action-title { color: #111827; font-size: 1.0625rem; font-weight: 700; }
    .dark .wa-dash-action-title { color: #f9fafb; }
    .wa-dash-action-desc {
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
        color: #6b7280;
        font-size: 0.875rem;
    }
    .dark .wa-dash-action-desc { color: #d1d5db; }
</style>

    <div class="wa-dash-page">
        <x-whatsapp.webhook-banner :account="$this->whatsappAccount" />

        @unless($hasWhatsAppSetup)
            <x-filament::section class="wa-dash-notice wa-dash-notice--danger">
                <div class="flex items-start gap-4">
                    <span class="wa-dash-notice-icon">
                        <x-heroicon-o-exclamation-triangle class="h-6 w-6" />
                    </span>
                    <div class="flex-1">
                        <h3 class="wa-dash-notice-title text-lg font-semibold">WhatsApp Account Not Configured</h3>
                        <p class="wa-dash-notice-body mt-1 mb-4 text-sm">
                            Set up your WhatsApp account before sending messages or running campaigns. Connecting the WhatsApp Business API takes a few minutes.
                        </p>
                        <x-filament::button
                            tag="a"
                            href="{{ route('filament.admin.pages.whats-app-setup', ['tenant' => $this->getTenantSlug()]) }}"
                            color="success"
                            icon="heroicon-m-cog-6-tooth"
                        >
                            Setup WhatsApp Account
                        </x-filament::button>
                    </div>
                </div>
            </x-filament::section>
        @endunless

        @if($this->whatsappAccount?->isSelfManaged())
            <x-filament::section class="wa-dash-notice">
                <div class="flex items-start gap-4">
                    <span class="wa-dash-notice-icon">
                        <x-heroicon-o-information-circle class="h-6 w-6" />
                    </span>
                    <div class="flex-1">
                        <h3 class="wa-dash-notice-title text-lg font-semibold">Credits Managed by Meta</h3>
                        <p class="wa-dash-notice-body mt-1 text-sm">
                            You're on Self Managed billing. Meta charges you directly, so no credits are deducted from this app.
                        </p>
                    </div>
                </div>
            </x-filament::section>
        @elseif($this->creditBalance && $this->creditBalance->remaining_credits > 0)
            <x-filament::section>
                <div class="flex flex-col items-start gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 class="text-lg font-bold text-gray-950 dark:text-white">Message Credits</h2>
                        <p class="text-sm text-gray-500 dark:text-gray-400">One credit sends one WhatsApp message</p>
                    </div>
                    <x-filament::button
                        tag="a"
                        href="{{ route('filament.admin.pages.purchase-credits', ['tenant' => $this->getTenantSlug()]) }}"
                        icon="heroicon-m-shopping-cart"
                    >
                        Purchase More
                    </x-filament::button>
                </div>

                <div>
                    <div class="flex items-center justify-between text-sm">
                        <span class="wa-dash-num font-medium text-gray-700 dark:text-gray-200">
                            {{ number_format($this->creditBalance->remaining_credits) }} credits remaining
                        </span>
                        <span class="wa-dash-num text-gray-500 dark:text-gray-400">
                            {{ number_format($this->creditBalance->total_credits) }} total
                        </span>
                    </div>

                    @php
                        $usedPercentage = (int) ($this->creditBalance->getUsagePercentage() ?? 0);
                        $remainingPercentage = 100 - $usedPercentage;
                        $fillClass = $remainingPercentage < 20
                            ? 'wa-dash-progress-fill--low'
                            : ($remainingPercentage < 50 ? 'wa-dash-progress-fill--mid' : '');
                    @endphp

                    <div
                        class="wa-dash-progress-track mt-3"
                        role="progressbar"
                        aria-label="Credits used"
                        aria-valuemin="0"
                        aria-valuemax="100"
                        aria-valuenow="{{ $usedPercentage }}"
                    >
                        <div class="wa-dash-progress-fill {{ $fillClass }}" style="width: {{ $remainingPercentage }}%"></div>
                    </div>

                    <p class="wa-dash-num mt-2 text-xs text-gray-500 dark:text-gray-400">
                        {{ $usedPercentage }}% of your credits used this period
                    </p>
                </div>
            </x-filament::section>
        @else
            <x-filament::section class="wa-dash-notice wa-dash-notice--warning">
                <div class="flex items-start gap-4">
                    <span class="wa-dash-notice-icon">
                        <x-heroicon-o-exclamation-triangle class="h-6 w-6" />
                    </span>
                    <div class="flex-1">
                        <h3 class="wa-dash-notice-title text-lg font-semibold">No Credits Available</h3>
                        <p class="wa-dash-notice-body mt-1 mb-4 text-sm">
                            Purchase credits to start sending WhatsApp messages and campaigns. Each message uses one credit.
                        </p>
                        <x-filament::button
                            tag="a"
                            href="{{ route('filament.admin.pages.purchase-credits', ['tenant' => $this->getTenantSlug()]) }}"
                            color="warning"
                            icon="heroicon-m-shopping-cart"
                        >
                            Purchase Credits
                        </x-filament::button>
                    </div>
                </div>
            </x-filament::section>
        @endif

        <div aria-live="polite">
            <x-filament::section>
                <x-slot name="heading">This month's WhatsApp usage</x-slot>
                <x-slot name="description">Updated after every broadcast and delivery-status batch</x-slot>

                @php
                    $stats = [
                        [
                            'label' => 'Messages sent',
                            'value' => number_format($this->usageStats['messages_this_month'] ?? 0),
                            'desc' => 'Sent this month',
                            'icon' => 'heroicon-o-paper-airplane',
                            'tone' => 'primary',
                        ],
                        [
                            'label' => 'Delivered',
                            'value' => number_format($this->usageStats['delivered'] ?? 0),
                            'desc' => 'Reached their recipient',
                            'icon' => 'heroicon-o-check-circle',
                            'tone' => 'success',
                        ],
                        [
                            'label' => 'Failed',
                            'value' => number_format($this->usageStats['failed'] ?? 0),
                            'desc' => 'Could not be delivered',
                            'icon' => 'heroicon-o-x-circle',
                            'tone' => 'danger',
                        ],
                        [
                            'label' => 'Delivery rate',
                            'value' => ($this->usageStats['delivery_rate'] ?? 0) . '%',
                            'desc' => 'Delivered ÷ sent this month',
                            'icon' => 'heroicon-o-chart-bar',
                            'tone' => 'info',
                        ],
                    ];
                @endphp

                <div class="wa-dash-stats">
                    @foreach($stats as $stat)
                        <div class="wa-dash-stat">
                            <div class="flex items-center gap-2">
                                <x-icon name="{{ $stat['icon'] }}" class="wa-dash-stat-icon--{{ $stat['tone'] }} h-4 w-4" />
                                <p class="wa-dash-stat-label text-sm font-medium">{{ $stat['label'] }}</p>
                            </div>
                            <p class="wa-dash-stat-value mt-2 text-3xl font-semibold">{{ $stat['value'] }}</p>
                            <p class="wa-dash-stat-desc mt-1 text-xs">{{ $stat['desc'] }}</p>
                        </div>
                    @endforeach
                </div>
            </x-filament::section>
        </div>

        <x-filament::section>
            <x-slot name="heading">Quick Actions</x-slot>
            <x-slot name="description">Manage your WhatsApp communications</x-slot>

            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <a href="{{ route('filament.admin.resources.whats-app-templates.index', ['tenant' => $this->getTenantSlug()]) }}" wire:navigate class="wa-dash-action">
                    <div class="flex items-start justify-between gap-4">
                        <span class="wa-dash-action-icon">
                            <x-heroicon-o-document-text class="h-6 w-6" />
                        </span>
                        <x-heroicon-m-arrow-right class="wa-dash-action-arrow h-5 w-5" />
                    </div>
                    <div>
                        <h4 class="wa-dash-action-title">Templates</h4>
                        <p class="wa-dash-action-desc">Create and manage your WhatsApp message templates</p>
                    </div>
                </a>

                <a href="{{ route('filament.admin.pages.broadcast', ['tenant' => $this->getTenantSlug()]) }}" wire:navigate class="wa-dash-action">
                    <div class="flex items-start justify-between gap-4">
                        <span class="wa-dash-action-icon">
                            <x-heroicon-o-megaphone class="h-6 w-6" />
                        </span>
                        <x-heroicon-m-arrow-right class="wa-dash-action-arrow h-5 w-5" />
                    </div>
                    <div>
                        <h4 class="wa-dash-action-title">Broadcast</h4>
                        <p class="wa-dash-action-desc">Send campaigns to a chosen audience of members</p>
                    </div>
                </a>

                <a href="{{ route('filament.admin.resources.broadcast-series.index', ['tenant' => $this->getTenantSlug()]) }}" wire:navigate class="wa-dash-action">
                    <div class="flex items-start justify-between gap-4">
                        <span class="wa-dash-action-icon">
                            <x-heroicon-o-calendar-days class="h-6 w-6" />
                        </span>
                        <x-heroicon-m-arrow-right class="wa-dash-action-arrow h-5 w-5" />
                    </div>
                    <div>
                        <h4 class="wa-dash-action-title">Broadcast Series</h4>
                        <p class="wa-dash-action-desc">Review recurring campaigns, run history and timing</p>
                    </div>
                </a>

                <a href="{{ $this->broadcastLimitsUrl() }}" wire:navigate class="wa-dash-action">
                    <div class="flex items-start justify-between gap-4">
                        <span class="wa-dash-action-icon">
                            <x-heroicon-o-adjustments-horizontal class="h-6 w-6" />
                        </span>
                        <x-heroicon-m-arrow-right class="wa-dash-action-arrow h-5 w-5" />
                    </div>
                    <div>
                        <h4 class="wa-dash-action-title">Broadcast Limits</h4>
                        <p class="wa-dash-action-desc">Adjust the daily allowance and cooldown for broadcasts</p>
                    </div>
                </a>
            </div>
        </x-filament::section>
    </div>

    <x-filament-actions::modals />
</x-filament-panels::page>
