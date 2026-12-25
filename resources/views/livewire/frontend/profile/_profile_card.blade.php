<!-- Account Summary Card -->
<section aria-labelledby="account-details-heading" class="paper-card p-6 space-y-5">
    <div class="flex items-start justify-between gap-3">
        <div class="flex items-center gap-3.5 min-w-0">
            <div class="h-12 w-12 rounded-full bg-primary text-primary-container flex items-center justify-center text-lg font-headline font-bold shrink-0" aria-hidden="true">
                {{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($this->user->name, 0, 1)) }}
            </div>
            <div class="min-w-0 space-y-0.5">
                <h2 id="account-details-heading" class="font-headline font-bold text-base text-primary truncate">{{ $this->user->name }}</h2>
                <p class="text-xs text-on-surface-variant truncate">
                    {{ ucwords(str_replace('_', ' ', $this->user->roles->first()?->name ?? 'Gym Owner')) }}
                </p>
            </div>
        </div>

        @if($this->user->status === \App\Enums\UserStatus::ACTIVE)
            <span class="px-2.5 py-0.5 rounded-full text-xs font-medium bg-success-container text-on-success-container shrink-0">Active</span>
        @elseif($this->user->status === \App\Enums\UserStatus::UNDER_REVIEW)
            <span class="px-2.5 py-0.5 rounded-full text-xs font-medium bg-warning-container text-on-warning-container shrink-0">Under review</span>
        @else
            <span class="px-2.5 py-0.5 rounded-full text-xs font-medium bg-danger-container text-on-danger-container shrink-0">Inactive</span>
        @endif
    </div>

    <!-- Ruled Key-Value Details (no nested icon boxes) -->
    <dl class="divide-y divide-outline-variant border-t border-outline-variant text-sm">
        <div class="py-3 flex flex-col gap-0.5">
            <dt class="text-xs font-medium text-on-surface-variant">Email</dt>
            <dd class="text-on-surface font-medium truncate">{{ $this->user->email }}</dd>
        </div>

        <div class="py-3 flex flex-col gap-0.5">
            <dt class="text-xs font-medium text-on-surface-variant">Phone</dt>
            <dd class="text-on-surface font-medium tabular-nums">{{ $this->user->phone ?? 'Not provided' }}</dd>
        </div>

        <div class="py-3 flex items-center justify-between gap-2">
            <dt class="text-xs font-medium text-on-surface-variant">Branches</dt>
            <dd class="text-on-surface font-semibold tabular-nums">{{ $this->totalGymsCount }}</dd>
        </div>

        <div class="py-3 flex items-center justify-between gap-2">
            <dt class="text-xs font-medium text-on-surface-variant">Total members</dt>
            <dd class="text-on-surface font-semibold tabular-nums">{{ number_format($this->totalMembersCount) }}</dd>
        </div>
    </dl>

    @if($this->user->status === \App\Enums\UserStatus::UNDER_REVIEW)
        <div class="p-3.5 bg-warning-container/70 rounded-xl space-y-1 text-on-warning-container">
            <p class="text-xs font-semibold">Account under verification</p>
            <p class="text-xs leading-relaxed">Our team is reviewing your gym profile. You will be notified once verified.</p>
        </div>
    @elseif($this->user->status === \App\Enums\UserStatus::INACTIVE)
        <div class="p-3.5 bg-danger-container/75 rounded-xl space-y-1 text-on-danger-container">
            <p class="text-xs font-semibold">Account suspended</p>
            <p class="text-xs leading-relaxed">Your account is currently inactive. Contact support to restore access.</p>
        </div>
    @endif

    <div class="pt-1 flex flex-col gap-2">
        <button @click="showSettingsModal = true; settingsTab = 'profile'" type="button"
            class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-surface-container-low hover:bg-surface-container border border-outline hover:border-primary text-primary rounded-full transition-colors text-sm font-medium cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2">
            <span>Edit profile</span>
        </button>
        <button @click="showSettingsModal = true; settingsTab = 'security'" type="button"
            class="w-full inline-flex items-center justify-center gap-2 px-4 py-2 text-on-surface-variant hover:text-primary rounded-full transition-colors text-xs font-medium cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2">
            <span>Change password</span>
        </button>
    </div>
</section>

<!-- Support Contacts (ruled, no fake Online status or unverified reply-time claim) -->
<section aria-labelledby="support-heading" class="pt-5 px-1 border-t border-outline space-y-3">
    <h2 id="support-heading" class="font-headline font-bold text-sm text-primary">Need help?</h2>
    <p class="text-xs text-on-surface-variant leading-relaxed">
        Reach our team for biometric gates, WhatsApp templates, or billing questions.
    </p>

    @php
        $rawPhone = config('app.contact_phone', '+918469290865');
        $cleanPhone = preg_replace('/[^0-9]/', '', (string) $rawPhone);
        $gymName = $this->user->gyms->first()?->name ?? 'my gym';
        $waMessage = rawurlencode("Hi FluxFitness Support Team, I am {$this->user->name} from {$gymName} (Email: {$this->user->email}). I need assistance with my account.");
        $waUrl = "https://wa.me/{$cleanPhone}?text={$waMessage}";
    @endphp

    <div class="flex flex-col divide-y divide-outline-variant text-sm">
        <a href="{{ $waUrl }}" target="_blank" rel="noopener noreferrer"
            class="py-2.5 flex items-center justify-between text-primary hover:text-primary-dim font-medium transition-colors">
            <span class="inline-flex items-center gap-2">
                <span class="material-symbols-outlined text-base text-success" aria-hidden="true">chat</span>
                <span>WhatsApp support</span>
            </span>
            <span class="material-symbols-outlined text-base text-on-surface-variant" aria-hidden="true">open_in_new</span>
        </a>
        <a href="tel:{{ config('app.contact_phone') }}"
            class="py-2.5 flex items-center justify-between text-on-surface hover:text-primary transition-colors">
            <span class="inline-flex items-center gap-2">
                <span class="material-symbols-outlined text-base text-primary" aria-hidden="true">call</span>
                <span class="tabular-nums">{{ config('app.contact_phone') }}</span>
            </span>
        </a>
        <a href="mailto:{{ config('app.contact_email') }}"
            class="py-2.5 flex items-center justify-between text-on-surface hover:text-primary transition-colors">
            <span class="inline-flex items-center gap-2 min-w-0">
                <span class="material-symbols-outlined text-base text-primary shrink-0" aria-hidden="true">mail</span>
                <span class="truncate">{{ config('app.contact_email') }}</span>
            </span>
        </a>
    </div>
</section>
