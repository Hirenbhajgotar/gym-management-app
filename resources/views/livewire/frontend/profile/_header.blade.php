<!-- Flash Messages -->
@if (session()->has('success'))
    <div role="status" class="mb-6 px-4 py-3 rounded-2xl bg-success-container border border-success/20 flex items-start gap-2.5 text-on-success-container">
        <span class="material-symbols-outlined filled text-success text-lg shrink-0 mt-0.5" aria-hidden="true">check_circle</span>
        <p class="flex-1 text-sm font-medium">{{ session('success') }}</p>
    </div>
@endif

@if (session()->has('error'))
    <div role="alert" class="mb-6 px-4 py-3 rounded-2xl bg-danger-container border border-danger/20 flex items-start gap-2.5 text-on-danger-container">
        <span class="material-symbols-outlined filled text-danger text-lg shrink-0 mt-0.5" aria-hidden="true">error</span>
        <p class="flex-1 text-sm font-medium">{{ session('error') }}</p>
    </div>
@endif

<!-- Compact Account Header (no kicker, no hero-metric card, no jump-pill clutter) -->
<header class="pb-6 mb-8 border-b border-outline flex flex-col sm:flex-row sm:items-end justify-between gap-4">
    <div class="space-y-1 min-w-0">
        <h1 class="font-headline font-extrabold text-2xl sm:text-3xl tracking-tight text-primary break-words">
            {{ $this->user->name }}
        </h1>
        <p class="text-sm text-on-surface-variant">
            Manage your account, gym branches, subscription plan, and GST invoices.
        </p>
    </div>

    <div class="flex items-center gap-2.5 shrink-0">
        <button @click="showSettingsModal = true; settingsTab = 'profile'" type="button"
            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-full bg-white hover:bg-surface-container border border-outline hover:border-primary text-sm font-medium text-on-surface transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2">
            <span class="material-symbols-outlined text-base text-primary" aria-hidden="true">manage_accounts</span>
            <span>Settings</span>
        </button>

        <button wire:click="logout" wire:loading.attr="disabled"
            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-full bg-white hover:bg-danger-container/60 border border-outline hover:border-danger/40 text-sm font-medium text-danger transition-colors cursor-pointer disabled:opacity-60 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-danger focus-visible:ring-offset-2">
            <span wire:loading.remove wire:target="logout" class="inline-flex items-center gap-1.5">
                <span class="material-symbols-outlined text-base" aria-hidden="true">logout</span>
                <span>Sign out</span>
            </span>
            <span wire:loading.flex wire:target="logout" class="items-center gap-1.5">
                <svg class="w-4 h-4 animate-spin text-danger" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                </svg>
                <span>Signing out…</span>
            </span>
        </button>
    </div>
</header>
